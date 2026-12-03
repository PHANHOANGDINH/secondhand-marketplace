<?php

namespace App\Services;

use App\Enums\ReturnStatus;
use App\Enums\ShopOrderStatus;
use App\Models\AdvisorCatalogDocument;
use App\Models\AdvisorDocument;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Xây dựng chỉ mục tìm kiếm (vector) cho chatbot tư vấn giá.
 *
 * Builds the advisor's search index:
 *  - sold items of completed shop orders (cash collected or paid online), leaving out items refunded through
 *    a return. Each item becomes an anonymised text: product, category, condition, unit price, quantity, how it
 *    was sold, shop and month. Buyer data is never read.
 *  - public listings and upcoming/live auctions (AdvisorCatalog), from their stable text only.
 * Only new or changed texts are embedded; rows that stopped qualifying are removed.
 */
class AdvisorIndexService
{
    private const CONDITIONS = ['LIKE_NEW' => 'như mới', 'GOOD' => 'tốt', 'FAIR' => 'khá', 'POOR' => 'cũ, còn dùng được'];

    public function __construct(private GeminiClient $gemini, private AdvisorCatalog $catalog) {}

    /** Các món đã bán thành công và không bị hoàn tiền. */
    public static function eligible(): Builder
    {
        return OrderItem::query()
            ->whereHas('shopOrder', fn (Builder $parts) => $parts->where('status', ShopOrderStatus::COMPLETED))
            ->whereNotIn('order_items.id', (array) config('advisor.excluded_order_items'))
            ->whereNotExists(fn ($q) => $q->from('return_requests')->whereColumn('return_requests.order_item_id', 'order_items.id')->where('return_requests.status', ReturnStatus::REFUNDED->value));
    }

    /**
     * Cập nhật chỉ mục: thêm mới, sửa thay đổi, xóa món không còn phù hợp.
     *
     * @return array{added: int, updated: int, removed: int, pending: int}
     */
    public function sync(int $limit = 200): array
    {
        $orders = $this->syncOrders($limit);
        $catalog = $this->syncCatalog(max(0, $limit - $orders['added'] - $orders['updated']));

        return array_map(fn (string $key): int => $orders[$key] + $catalog[$key], ['added' => 'added', 'updated' => 'updated', 'removed' => 'removed', 'pending' => 'pending']);
    }

    /**
     * Đồng bộ phần tin đang bán và phiên đấu giá.
     *
     * @return array{added: int, updated: int, removed: int, pending: int}
     */
    private function syncCatalog(int $limit): array
    {
        $model = $this->gemini->embeddingModel();
        $dimensions = (int) config('advisor.dimensions');
        $docs = $this->catalog->documents();
        $existing = AdvisorCatalogDocument::get(['id', 'source_type', 'source_id', 'content_hash', 'model', 'dimensions'])->keyBy(fn ($doc): string => $doc->source_type.':'.$doc->source_id);
        // Listings sold or hidden, auctions ended or cancelled: out of the index.
        $gone = $existing->keys()->diff(array_keys($docs));
        $removed = $gone->isEmpty() ? 0 : AdvisorCatalogDocument::whereIn('id', $gone->map(fn (string $key) => $existing[$key]->id)->values())->delete();
        $todo = array_values(array_filter($docs, function (array $doc, string $key) use ($existing, $model, $dimensions): bool {
            $row = $existing->get($key);

            return ! $row || $row->content_hash !== hash('sha256', $doc['text']) || $row->model !== $model || $row->dimensions !== $dimensions;
        }, ARRAY_FILTER_USE_BOTH));
        $batch = array_slice($todo, 0, max(0, $limit));
        $result = ['added' => 0, 'updated' => 0, 'removed' => $removed, 'pending' => count($todo) - count($batch)];
        if ($batch === []) {
            return $result;
        }
        $vectors = $this->gemini->embedDocuments(array_map(fn (array $doc): array => ['title' => $doc['title'], 'text' => $doc['text']], $batch));
        DB::transaction(function () use ($batch, $vectors, $model, &$result): void {
            foreach ($batch as $index => $doc) {
                $values = $vectors[$index];
                $row = AdvisorCatalogDocument::where('source_type', $doc['type'])->where('source_id', $doc['id'])->lockForUpdate()->first();
                $data = ['content' => $doc['text'], 'content_hash' => hash('sha256', $doc['text']), 'model' => $model, 'dimensions' => count($values), 'embedding' => AdvisorDocument::pack($values)];
                $row ? $row->update($data) : AdvisorCatalogDocument::create(['source_type' => $doc['type'], 'source_id' => $doc['id'], ...$data]);
                $result[$row ? 'updated' : 'added']++;
            }
        });

        return $result;
    }

    /**
     * Đồng bộ phần món đã bán trong đơn hoàn tất.
     *
     * @return array{added: int, updated: int, removed: int, pending: int}
     */
    private function syncOrders(int $limit): array
    {
        $model = $this->gemini->embeddingModel();
        $dimensions = (int) config('advisor.dimensions');
        $items = self::eligible()->with('shopOrder:id,shop_id,completed_at')->orderBy('id')->get(['id', 'shop_order_id', 'product_id', 'product_name', 'product_price', 'quantity', 'auction_id']);
        $existing = AdvisorDocument::whereIn('order_item_id', $items->pluck('id'))->get(['id', 'order_item_id', 'content_hash', 'model', 'dimensions'])->keyBy('order_item_id');
        $texts = $this->describe($items);
        $todo = [];
        foreach ($items as $item) {
            $hash = hash('sha256', $texts[$item->id]);
            $doc = $existing->get($item->id);
            if (! $doc || $doc->content_hash !== $hash || $doc->model !== $model || $doc->dimensions !== $dimensions) {
                $todo[] = $item;
            }
        }
        // Items that stopped qualifying (e.g. refunded later) leave the index.
        $removed = AdvisorDocument::whereNotIn('order_item_id', $items->pluck('id'))->delete();
        $batch = array_slice($todo, 0, max(0, $limit));
        $result = ['added' => 0, 'updated' => 0, 'removed' => $removed, 'pending' => count($todo) - count($batch)];
        if ($batch === []) {
            return $result;
        }
        $vectors = $this->gemini->embedDocuments(array_map(fn (OrderItem $item): array => ['title' => $item->product_name, 'text' => $texts[$item->id]], $batch));
        DB::transaction(function () use ($batch, $vectors, $texts, $model, &$result): void {
            foreach ($batch as $index => $item) {
                $values = $vectors[$index];
                $doc = AdvisorDocument::where('order_item_id', $item->id)->lockForUpdate()->first();
                $data = ['content' => $texts[$item->id], 'content_hash' => hash('sha256', $texts[$item->id]), 'model' => $model, 'dimensions' => count($values), 'embedding' => AdvisorDocument::pack($values)];
                $doc ? $doc->update($data) : AdvisorDocument::create(['order_item_id' => $item->id, ...$data]);
                $result[$doc ? 'updated' : 'added']++;
            }
        });

        return $result;
    }

    /**
     * Viết mô tả ẩn danh cho từng món đã bán (không đọc dữ liệu người mua).
     *
     * @return array<int, string> order item id => text
     */
    public function describe(Collection $items): array
    {
        $products = Product::withTrashed()->whereIn('id', $items->pluck('product_id'))->get(['id', 'category_id', 'condition'])->keyBy('id');
        $categories = Category::whereIn('id', $products->pluck('category_id'))->with('parent:id,name')->get(['id', 'name', 'parent_id'])->keyBy('id');
        $shops = Shop::withTrashed()->whereIn('id', $items->pluck('shopOrder.shop_id'))->get(['id', 'name', 'province_code'])->keyBy('id');
        $negotiated = DB::table('price_offers')->where('status', 'ORDERED')->whereIn('order_id', DB::table('shop_orders')->whereIn('id', $items->pluck('shop_order_id'))->select('order_id'))
            ->pluck('product_id', 'order_id');
        $orders = DB::table('shop_orders')->whereIn('id', $items->pluck('shop_order_id'))->pluck('order_id', 'id');
        $texts = [];
        foreach ($items as $item) {
            $product = $products->get($item->product_id);
            $category = $product ? $categories->get($product->category_id) : null;
            $shop = $shops->get($item->shopOrder->shop_id);
            $province = $shop ? config('provinces.list.'.$shop->province_code) : null;
            $condition = $product?->condition ? (self::CONDITIONS[$product->condition->value] ?? null) : null;
            $how = $item->auction_id ? 'thắng đấu giá' : (($negotiated[$orders[$item->shop_order_id] ?? 0] ?? null) === $item->product_id ? 'giá thỏa thuận với người bán' : 'mua theo giá đăng');
            $lines = [
                'Sản phẩm đã bán: '.$item->product_name,
                $category ? 'Danh mục: '.($category->parent ? $category->parent->name.' > ' : '').$category->name : null,
                $condition ? 'Tình trạng: '.$condition : null,
                'Giá bán: '.number_format((float) $item->product_price, 0, ',', '.').' ₫ mỗi sản phẩm, số lượng '.$item->quantity,
                'Cách bán: '.$how,
                $shop ? 'Gian hàng: '.$shop->name.($province ? ' ('.$province.')' : '') : null,
                $item->shopOrder->completed_at ? 'Hoàn tất: tháng '.$item->shopOrder->completed_at->copy()->setTimezone(SellerReportRange::TIMEZONE)->format('m/Y') : null,
            ];
            $texts[$item->id] = implode("\n", array_filter($lines));
        }

        return $texts;
    }
}
