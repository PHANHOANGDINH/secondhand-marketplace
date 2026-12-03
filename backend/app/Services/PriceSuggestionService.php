<?php

namespace App\Services;

use App\Enums\ProductStatus;
use App\Enums\ReturnStatus;
use App\Enums\ShopOrderStatus;
use App\Models\Category;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gợi ý khoảng giá cho tin đăng mới, dựa trên dữ liệu thật của sàn.
 *
 * Price range for a new listing from what similar items really sold for (completed orders, not refunded),
 * then what similar items are listed at. Every number comes from the database; nothing is guessed.
 * Narrowing: same category -> words of the name -> same condition, each only when enough samples remain;
 * too few in the category widens to its sibling categories.
 */
class PriceSuggestionService
{
    public const MIN_SAMPLES = 3;

    private const LIMIT = 300;

    /** Words too common in listing titles to say anything about the item. */
    private const STOP_WORDS = ['ban', 'bán', 'can', 'cần', 'cho', 'con', 'còn', 'cũ', 'cu', 'mới', 'moi', 'như', 'nhu', 'hàng', 'hang', 'đồ', 'do', 'và', 'va', 'của', 'cua', 'các', 'cac', 'pass', 'thanh', 'lý', 'ly', 'giá', 'gia', 'rẻ', 're', 'tốt', 'tot', 'the', 'and', 'for'];

    /** Tính giá thấp, trung vị và cao từ các món tương tự. */
    public function suggest(int $categoryId, ?string $condition, string $name, ?int $excludeProductId = null): array
    {
        $categories = [$categoryId];
        $rows = $this->samples($categories, $excludeProductId);
        $scope = 'category';
        if ($rows->count() < self::MIN_SAMPLES) {
            $parent = Category::whereKey($categoryId)->value('parent_id');
            if ($parent !== null) {
                $categories = Category::where('parent_id', $parent)->pluck('id')->push($parent)->all();
                $rows = $this->samples($categories, $excludeProductId);
                $scope = 'related_categories';
            }
        }

        $tokens = self::tokens($name);
        $pool = $rows;
        $basis = $scope;
        if ($tokens !== []) {
            $rows->each(function (object $row) use ($tokens): void {
                $row->score = count(array_intersect($tokens, self::tokens($row->name)));
            });
            $similar = $rows->filter(fn (object $row): bool => $row->score >= max(1, (int) ceil(count($tokens) / 3)));
            if ($similar->count() >= self::MIN_SAMPLES) {
                $pool = $similar->sortByDesc('score')->values();
                $basis = 'similar_name';
            }
        }
        $conditionMatched = false;
        if ($condition !== null) {
            $same = $pool->where('condition', $condition);
            if ($same->count() >= self::MIN_SAMPLES) {
                $pool = $same->values();
                $conditionMatched = true;
            }
        }
        $sold = $pool->where('kind', 'SOLD');
        $prices = ($sold->count() >= self::MIN_SAMPLES ? $sold : $pool)->pluck('price')->map(fn ($price): string => bcadd((string) $price, '0', 2))->sort(fn (string $a, string $b): int => bccomp($a, $b, 2))->values();

        if ($prices->count() < self::MIN_SAMPLES) {
            return ['enough' => false, 'sample_size' => $prices->count(), 'minimum' => self::MIN_SAMPLES];
        }

        return [
            'enough' => true,
            'low' => self::round(self::quantile($prices, 0.25)),
            'median' => self::round(self::quantile($prices, 0.5)),
            'high' => self::round(self::quantile($prices, 0.75)),
            'sample_size' => $prices->count(),
            'sold_count' => $sold->count(),
            'listed_count' => $pool->where('kind', 'LISTED')->count(),
            'from_sold' => $sold->count() >= self::MIN_SAMPLES,
            'basis' => $basis,
            'condition_matched' => $conditionMatched,
            'examples' => $pool->take(5)->map(fn (object $row): array => ['name' => $row->name, 'price' => bcadd((string) $row->price, '0', 2), 'kind' => $row->kind, 'condition' => $row->condition])->values()->all(),
        ];
    }

    /** Lấy mẫu: món đã bán trong một năm và tin đang đăng. */
    private function samples(array $categories, ?int $exclude): Collection
    {
        $since = now()->subYear()->format('Y-m-d H:i:s.u');
        $sold = DB::table('order_items as i')
            ->join('shop_orders as s', 's.id', '=', 'i.shop_order_id')
            ->join('products as p', 'p.id', '=', 'i.product_id')
            ->where('s.status', ShopOrderStatus::COMPLETED->value)->where('s.completed_at', '>=', $since)
            ->whereIn('p.category_id', $categories)
            ->when($exclude, fn ($q) => $q->where('p.id', '!=', $exclude))
            ->whereNotExists(fn ($q) => $q->from('return_requests as r')->whereColumn('r.order_item_id', 'i.id')->where('r.status', ReturnStatus::REFUNDED->value))
            ->orderByDesc('s.completed_at')->limit(self::LIMIT)
            ->get(['i.product_name as name', 'i.product_price as price', 'p.condition'])
            ->each(fn (object $row) => $row->kind = 'SOLD');
        $listed = DB::table('products as p')->whereNull('p.deleted_at')->where('p.status', ProductStatus::ACTIVE->value)
            ->whereIn('p.category_id', $categories)
            ->when($exclude, fn ($q) => $q->where('p.id', '!=', $exclude))
            ->orderByDesc('p.updated_at')->limit(self::LIMIT)
            ->get(['p.name', 'p.price', 'p.condition'])
            ->each(fn (object $row) => $row->kind = 'LISTED');

        return $sold->concat($listed)->values();
    }

    /**
     * Tách tên sản phẩm thành các từ có nghĩa.
     *
     * Lower-case words of a title (accents kept), without stop words, numbers kept ("128gb", "13").
     */
    public static function tokens(string $name): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', Str::lower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($words, fn (string $word): bool => mb_strlen($word) >= 2 && ! in_array($word, self::STOP_WORDS, true))));
    }

    /**
     * Lấy giá tại một phân vị.
     *
     * Nearest-rank (lower) quantile of sorted decimal strings.
     */
    private static function quantile(Collection $sorted, float $p): string
    {
        return $sorted[(int) floor(($sorted->count() - 1) * $p)];
    }

    /**
     * Làm tròn đến nghìn đồng.
     *
     * To the nearest 1.000 VND, never below 1.000.
     */
    private static function round(string $amount): string
    {
        $thousands = bcdiv(bcadd($amount, '500', 2), '1000', 0);

        return bcmul(bccomp($thousands, '1', 0) < 0 ? '1' : $thousands, '1000', 2);
    }
}
