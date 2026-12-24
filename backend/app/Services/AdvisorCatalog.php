<?php

namespace App\Services;

use App\Enums\AuctionStatus;
use App\Enums\ServicePackageType;
use App\Models\Auction;
use App\Models\Category;
use App\Models\ListingBoost;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Nguồn dữ liệu chatbot có thể gợi ý: tin đang bán và phiên đấu giá sắp hoặc đang diễn ra.
 *
 * What the advisor can recommend now: public listings that can be bought at their price, and auctions that
 * are upcoming or running. `embedText` holds only what rarely changes (it is what gets embedded);
 * `contextText` and `source` are built fresh from the database when answering, with current prices.
 */
class AdvisorCatalog
{
    private const CONDITIONS = ['LIKE_NEW' => 'như mới', 'GOOD' => 'tốt', 'FAIR' => 'khá', 'POOR' => 'cũ, còn dùng được'];

    public function __construct(private ProductQuery $products, private AuctionService $auctionQuery) {}

    /**
     * Các tin mua được ngay theo giá niêm yết.
     *
     * Listings buyable at their price (a listing held by an auction is offered through the auction).
     */
    public function listings(): Builder
    {
        return $this->products->publicVisible()->whereDoesntHave('auctionClaim');
    }

    /** Các phiên đấu giá sắp hoặc đang diễn ra. */
    public function auctions(): Builder
    {
        return $this->auctionQuery->publicQuery()->whereIn('status', [AuctionStatus::SCHEDULED, AuctionStatus::LIVE])->where('ends_at', '>', now());
    }

    /**
     * Toàn bộ tài liệu cần đưa vào chỉ mục tìm kiếm.
     *
     * Everything to index, keyed "PRODUCT:id" / "AUCTION:id".
     *
     * @return array<string, array{type: string, id: int, title: string, text: string}>
     */
    public function documents(): array
    {
        $products = $this->listings()->get(['id', 'shop_id', 'category_id', 'name', 'description', 'condition']);
        $auctions = $this->auctions()->get();
        $auctionProducts = Product::whereIn('id', $auctions->pluck('product_id'))->get(['id', 'shop_id', 'category_id', 'name', 'description', 'condition'])->keyBy('id');
        $this->preload($products->concat($auctionProducts->values()));
        $out = [];
        foreach ($products as $product) {
            $out['PRODUCT:'.$product->id] = ['type' => 'PRODUCT', 'id' => $product->id, 'title' => $product->name, 'text' => "Tin đang bán: {$product->name}\n".$this->stable($product)];
        }
        foreach ($auctions as $auction) {
            $product = $auctionProducts->get($auction->product_id);
            if ($product) {
                $out['AUCTION:'.$auction->id] = ['type' => 'AUCTION', 'id' => $auction->id, 'title' => $product->name, 'text' => "Phiên đấu giá: {$product->name}\n".$this->stable($product)];
            }
        }

        return $out;
    }

    /**
     * Đọc lại giá và tình trạng mới nhất của các tài liệu tìm được; bỏ món không còn bán.
     *
     * Fresh context and source for the given documents; ones that stopped qualifying are left out.
     *
     * @param  list<array{type: string, id: int}>  $refs
     * @return array<string, array{text: string, source: array}>
     */
    public function fresh(array $refs): array
    {
        $productIds = array_column(array_filter($refs, fn ($r) => $r['type'] === 'PRODUCT'), 'id');
        $auctionIds = array_column(array_filter($refs, fn ($r) => $r['type'] === 'AUCTION'), 'id');
        $products = $productIds ? $this->listings()->with('images')->whereIn('products.id', $productIds)->get()->keyBy('id') : collect();
        $auctions = $auctionIds ? $this->auctions()->whereIn('auctions.id', $auctionIds)->get()->keyBy('id') : collect();
        $auctionProducts = Product::with('images')->whereIn('id', $auctions->pluck('product_id'))->get()->keyBy('id');
        $this->preload($products->values()->concat($auctionProducts->values()));
        $paid = array_flip($this->paid($products->keys()->all()));
        $out = [];
        foreach ($refs as $ref) {
            $key = $ref['type'].':'.$ref['id'];
            if ($ref['type'] === 'PRODUCT' && ($product = $products->get($ref['id']))) {
                $price = $this->money($product->price);
                $was = $product->compare_at_price && bccomp((string) $product->compare_at_price, (string) $product->price, 2) > 0 ? ' (giá gốc '.$this->money($product->compare_at_price).')' : '';
                $out[$key] = [
                    'text' => (isset($paid[$product->id]) ? "Tin ưu tiên (người bán mua gói nâng cấp để được giới thiệu)\n" : '')
                        ."Tin đang bán (mua được ngay): {$product->name}\nGiá: {$price}{$was}\nCòn: {$product->stock_quantity}\n".$this->stable($product),
                    'source' => ['kind' => 'LISTING', 'product_name' => $product->name, 'price' => (string) $product->price, 'route' => '/products/'.$product->slug,
                        'condition' => $this->condition($product), 'image' => self::photo($product), 'sponsored' => isset($paid[$product->id])],
                ];
            }
            if ($ref['type'] === 'AUCTION' && ($auction = $auctions->get($ref['id'])) && ($product = $auctionProducts->get($auction->product_id))) {
                $running = $auction->starts_at->isPast();
                $current = $auction->bids_count > 0 ? $auction->current_price : $auction->start_price;
                $timing = $running ? 'Đang diễn ra, kết thúc lúc '.$this->time($auction->ends_at) : 'Sắp diễn ra, bắt đầu lúc '.$this->time($auction->starts_at).', kết thúc lúc '.$this->time($auction->ends_at);
                $out[$key] = [
                    'text' => "Phiên đấu giá: {$product->name}\n{$timing}\nGiá khởi điểm: ".$this->money($auction->start_price)
                        .($auction->bids_count > 0 ? "\nGiá cao nhất hiện tại: ".$this->money($auction->current_price)." ({$auction->bids_count} lượt trả giá)" : "\nChưa có lượt trả giá")
                        ."\nBước giá: ".$this->money($auction->bid_increment)."\n".$this->stable($product),
                    'source' => ['kind' => 'AUCTION', 'product_name' => $product->name, 'price' => (string) $current, 'route' => '/auctions/'.$auction->id,
                        'starts_at' => $auction->starts_at->toISOString(), 'ends_at' => $auction->ends_at->toISOString(), 'running' => $running,
                        'condition' => $this->condition($product), 'image' => self::photo($product)],
                ];
            }
        }

        return $out;
    }

    /** Tình trạng của món đồ bằng chữ, nếu có. */
    private function condition(Product $product): ?string
    {
        return $product->condition ? (self::CONDITIONS[$product->condition->value] ?? null) : null;
    }

    /**
     * Ảnh đại diện của tin đăng.
     *
     * The primary photo (or the first one) of a listing, as the screen shows it; null without photos.
     * The product's images must be loaded.
     */
    public static function photo(Product $product): ?string
    {
        $image = $product->images->firstWhere('is_primary', true) ?? $product->images->sortBy('sort_order')->first();
        if (! $image) {
            return null;
        }

        return $image->image_path === 'placeholders/product.svg' ? asset('placeholders/product.svg') : Storage::disk('public')->url($image->image_path);
    }

    /**
     * Danh mục của các tin / phiên đấu giá.
     *
     * The categories of these listings and auctions.
     *
     * @param  list<array{type: string, id: int}>  $refs
     * @return list<int>
     */
    public function categories(array $refs): array
    {
        $ids = fn (string $type): array => array_column(array_filter($refs, fn (array $ref): bool => $ref['type'] === $type), 'id');
        $products = [...$ids('PRODUCT'), ...Auction::whereIn('id', $ids('AUCTION'))->pluck('product_id')->all()];

        return Product::whereIn('id', $products)->distinct()->pluck('category_id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * Các phiên đấu giá cùng danh mục, sắp kết thúc sớm nhất, để giới thiệu thêm.
     *
     * The soonest upcoming or running auctions of the same kinds of item, to introduce as well; none without a kind.
     *
     * @param  list<int>  $categoryIds
     */
    public function promoted(int $limit, array $categoryIds, array $exceptIds = []): array
    {
        if ($limit < 1 || $categoryIds === []) {
            return [];
        }

        return $this->auctions()->whereNotIn('auctions.id', $exceptIds)
            ->whereIn('auctions.product_id', Product::query()->select('id')->whereIn('category_id', $categoryIds))
            ->orderBy('ends_at')->orderBy('auctions.id')->limit($limit)->pluck('auctions.id')
            ->map(fn ($id): array => ['type' => 'AUCTION', 'id' => (int) $id])->all();
    }

    /**
     * Tin trả phí: đang chạy Tin ưu tiên hoặc Tin nổi bật, hoặc thuộc Cửa hàng Pro đang chạy.
     *
     * @param  list<int>  $productIds
     * @return list<int>
     */
    public function paid(array $productIds): array
    {
        return $productIds === [] ? [] : $this->paidOnly(Product::query()->whereIn('products.id', $productIds))->pluck('products.id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * Các tin trả phí cùng danh mục, làm mới gần nhất trước, để giới thiệu thêm.
     *
     * @return list<array{type: string, id: int}>
     */
    public function sponsored(int $limit, array $categoryIds, array $exceptIds = []): array
    {
        if ($limit < 1 || $categoryIds === []) {
            return [];
        }

        $now = now()->format('Y-m-d H:i:s.u');

        // Mall Vàng shops' listings first, then the most recently renewed.
        return $this->paidOnly($this->listings())->whereIn('products.category_id', $categoryIds)->whereNotIn('products.id', $exceptIds)
            ->orderByRaw("EXISTS (SELECT 1 FROM listing_boosts gold WHERE gold.shop_id = products.shop_id AND gold.type = 'PRO_SHOP' AND gold.mall_tier = 'GOLD'"
                .' AND gold.status = ? AND gold.starts_at <= ? AND (gold.ends_at IS NULL OR gold.ends_at > ?)) DESC', [ListingBoost::ACTIVE, $now, $now])
            // shop_id is selected too: TiDB rejects a correlated ORDER BY subquery on a column the query does not select.
            ->orderByRaw('COALESCE(products.bumped_at, products.created_at) DESC')->orderByDesc('products.id')->limit($limit)
            ->toBase()->get(['products.id', 'products.shop_id'])
            ->map(fn (object $row): array => ['type' => 'PRODUCT', 'id' => (int) $row->id])->all();
    }

    private function paidOnly(Builder $query): Builder
    {
        return $query->where(fn (Builder $paid) => $paid
            ->whereHas('boosts', fn (Builder $boost) => $boost->running()->whereIn('listing_boosts.type', [ServicePackageType::PRIORITY->value, ServicePackageType::HIGHLIGHT->value]))
            ->orWhereIn('products.shop_id', ListingBoost::running()->where('listing_boosts.type', ServicePackageType::PRO_SHOP->value)->select('listing_boosts.shop_id')));
    }

    private array $categories = [];

    private array $shops = [];

    /** Nạp sẵn danh mục và gian hàng để tránh truy vấn lặp. */
    private function preload(Collection $products): void
    {
        $this->categories = Category::whereIn('id', $products->pluck('category_id'))->with('parent:id,name')->get(['id', 'name', 'parent_id'])->keyBy('id')->all() + $this->categories;
        $this->shops = Shop::withTrashed()->whereIn('id', $products->pluck('shop_id'))->get(['id', 'name', 'province_code'])->keyBy('id')->all() + $this->shops;
    }

    /**
     * Phần mô tả ít thay đổi của sản phẩm, dùng để tạo vector.
     *
     * Name, category, condition, shop and the start of the description: what rarely changes.
     */
    private function stable(Product $product): string
    {
        $category = $this->categories[$product->category_id] ?? null;
        $shop = $this->shops[$product->shop_id] ?? null;
        $province = $shop ? config('provinces.list.'.$shop->province_code) : null;
        // The first paragraph only: later ones are notes such as picture credits.
        $about = Str::limit(trim(preg_split('/\R\s*\R/', (string) $product->description)[0] ?? ''), 300);
        $lines = [
            $category ? 'Danh mục: '.($category->parent ? $category->parent->name.' > ' : '').$category->name : null,
            $product->condition ? 'Tình trạng: '.(self::CONDITIONS[$product->condition->value] ?? $product->condition->value) : null,
            $shop ? 'Gian hàng: '.$shop->name.($province ? ' ('.$province.')' : '') : null,
            $about !== '' ? 'Mô tả: '.$about : null,
        ];

        return implode("\n", array_filter($lines));
    }

    /** Định dạng số tiền kiểu Việt Nam. */
    private function money($value): string
    {
        return number_format((float) $value, 0, ',', '.').' ₫';
    }

    /** Định dạng ngày giờ theo giờ Việt Nam. */
    private function time($value): string
    {
        return $value->setTimezone(SellerReportRange::TIMEZONE)->format('H:i d/m/Y');
    }
}
