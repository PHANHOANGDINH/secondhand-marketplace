<?php

namespace App\Services;

use App\Enums\ShopOrderStatus;
use App\Enums\UserActivityAction;
use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\UserActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Gợi ý cho bạn" từ 10 thao tác gần nhất.
 *
 * Products: the category and price range of the item seen last, and the keywords searched last; never an item the
 * user has seen or put in the cart, only listings on sale, never the user's own shop. Shops: the ones that come up
 * most in the ten actions, then shops selling in the same categories. Trusted shops get a light boost; demoted shops
 * (Shop::demoted) come after all the others. Guests and users without any action: best sellers of the last days,
 * then the newest listings.
 */
class ActivitySuggestionService
{
    private const PRODUCT_ACTIONS = [UserActivityAction::VIEW_PRODUCT, UserActivityAction::ADD_TO_CART];

    /** Điểm cộng nhẹ cho gian hàng uy tín. */
    private const TRUSTED_BOOST = 0.5;

    public function __construct(private ProductQuery $products, private ShopService $shops) {}

    /**
     * @return array{products: Collection<int, Product>, shops: Collection<int, Shop>, personalized: bool}
     */
    public function forUser(?User $user, int $limit = 12, int $shopLimit = 6): array
    {
        $activities = $user ? UserActivity::where('user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id')->limit(UserActivityService::LIMIT)->get() : collect();
        $ownShops = $user ? Shop::withTrashed()->where('owner_id', $user->id)->pluck('id')->all() : [];
        $seenIds = $activities->filter(fn (UserActivity $row): bool => in_array($row->action, self::PRODUCT_ACTIONS, true))->pluck('target_id')->unique()->values()->all();
        $seen = Product::withTrashed()->whereIn('id', $seenIds)->get(['id', 'shop_id', 'category_id', 'price'])->keyBy('id');
        $base = fn (): Builder => $this->products->publicVisible()
            ->when($seenIds !== [], fn (Builder $query) => $query->whereNotIn('products.id', $seenIds))
            ->when($ownShops !== [], fn (Builder $query) => $query->whereNotIn('products.shop_id', $ownShops));

        $scores = [];
        $add = function (iterable $ids, float $points) use (&$scores): void {
            foreach ($ids as $id) {
                $scores[$id] = ($scores[$id] ?? 0) + $points;
            }
        };
        $anchor = $activities->first(fn (UserActivity $row): bool => in_array($row->action, self::PRODUCT_ACTIONS, true) && $seen->has($row->target_id));
        $categories = [];
        if ($anchor) {
            $item = $seen[$anchor->target_id];
            $categories = array_values(array_filter([$item->category_id, Category::whereKey($item->category_id)->value('parent_id')]));
            $tolerance = (string) config('recommendations.similar_price_tolerance');
            $near = $base()->whereIn('category_id', $categories)
                ->whereBetween('price', [bcmul((string) $item->price, bcsub('1', $tolerance, 2), 2), bcmul((string) $item->price, bcadd('1', $tolerance, 2), 2)])
                ->orderByRaw('ABS(price - ?)', [(string) $item->price])->orderByDesc('id')->limit(40)->get(['products.id', 'products.category_id']);
            $add($near->pluck('id'), 3);
            $add($near->where('category_id', $item->category_id)->pluck('id'), 1);
        }
        $keywords = $activities->where('action', UserActivityAction::SEARCH)->pluck('keyword')->unique()->take(3);
        foreach ($keywords as $keyword) {
            $add($this->products->apply($base(), ['q' => $keyword], true)->orderByDesc('products.id')->limit(20)->pluck('products.id'), 2);
        }
        $personalized = $scores !== [];
        $ids = $this->rank($scores, $limit);
        if (count($ids) < $limit) {
            $ids = [...$ids, ...array_values(array_diff($this->fallback($base, $limit * 2), $ids))];
        }
        $ids = array_slice($this->demotedLast($ids), 0, $limit);
        $products = $this->products->related(Product::query()->whereIn('products.id', $ids))->get()->sortBy(fn (Product $product): int => array_search($product->id, $ids, true))->values();

        return ['products' => $products, 'shops' => $this->shopsFor($activities, $seen, $categories, $ownShops, $products, $shopLimit), 'personalized' => $personalized || $activities->isNotEmpty()];
    }

    /**
     * Xếp hạng theo điểm, cộng nhẹ cho gian hàng uy tín, rồi tin mới hơn.
     *
     * @param  array<int, float>  $scores
     * @return list<int>
     */
    private function rank(array $scores, int $limit): array
    {
        if ($scores === []) {
            return [];
        }
        $rows = Product::whereIn('products.id', array_keys($scores))->join('shops', 'shops.id', '=', 'products.shop_id')
            ->get(['products.id', 'products.published_at', 'shops.trusted_at']);

        return $rows->sort(function ($a, $b) use ($scores): int {
            $score = fn ($row): float => $scores[$row->id] + ($row->trusted_at !== null ? self::TRUSTED_BOOST : 0);

            return [$score($b), (string) $b->published_at, $b->id] <=> [$score($a), (string) $a->published_at, $a->id];
        })->take($limit)->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
    }

    /**
     * Đưa tin của gian hàng bị hạ hạng xuống cuối, giữ nguyên thứ tự còn lại.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function demotedLast(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $demoted = Product::whereIn('id', $ids)->whereIn('shop_id', Shop::withTrashed()->demoted()->select('id'))->pluck('id')->map(fn ($id): int => (int) $id)->all();

        return [...array_values(array_diff($ids, $demoted)), ...array_values(array_intersect($ids, $demoted))];
    }

    /**
     * Bán chạy trong khoảng gần đây, rồi tin mới nhất.
     *
     * @return list<int>
     */
    private function fallback(\Closure $base, int $limit): array
    {
        $since = now()->subDays((int) config('recommendations.window_days'));
        $sold = DB::table('order_items')->join('shop_orders', 'shop_orders.id', '=', 'order_items.shop_order_id')
            ->where('order_items.created_at', '>=', $since)->where('shop_orders.status', '!=', ShopOrderStatus::CANCELLED->value)
            ->selectRaw('order_items.product_id, SUM(order_items.quantity) AS sold')->groupBy('order_items.product_id');
        $best = $base()->joinSub($sold, 'sold', 'sold.product_id', '=', 'products.id')->orderByDesc('sold.sold')->orderByDesc('products.id')->limit($limit)->pluck('products.id');
        $newest = $base()->orderByDesc('published_at')->orderByDesc('products.id')->limit($limit)->pluck('products.id');

        return $best->merge($newest)->map(fn ($id): int => (int) $id)->unique()->take($limit)->values()->all();
    }

    /**
     * Gian hàng: xuất hiện nhiều nhất trong 10 thao tác, rồi cùng danh mục; mặc định là gian hàng của các món gợi ý.
     *
     * @param  Collection<int, Product>  $seen
     * @param  list<int>  $categories
     * @param  Collection<int, Product>  $suggested
     * @return Collection<int, Shop>
     */
    private function shopsFor(Collection $activities, Collection $seen, array $categories, array $ownShops, Collection $suggested, int $limit): Collection
    {
        $scores = [];
        foreach ($activities as $row) {
            $shopId = $row->action === UserActivityAction::VIEW_SHOP ? $row->target_id : ($seen[$row->target_id]->shop_id ?? null);
            if ($shopId !== null) {
                $scores[(int) $shopId] = ($scores[(int) $shopId] ?? 0) + 2;
            }
        }
        if ($categories !== []) {
            $nearby = $this->products->publicVisible()->whereIn('category_id', $categories)
                ->selectRaw('shop_id, COUNT(*) AS listings')->groupBy('shop_id')->orderByDesc('listings')->limit(10)->pluck('shop_id');
            foreach ($nearby as $shopId) {
                $scores[(int) $shopId] = ($scores[(int) $shopId] ?? 0) + 1;
            }
        }
        foreach ($suggested as $product) {
            $scores[(int) $product->shop_id] = ($scores[(int) $product->shop_id] ?? 0) + 0.1;
        }
        foreach ($ownShops as $shopId) {
            unset($scores[(int) $shopId]);
        }
        if ($scores === []) {
            return collect();
        }

        $demoted = Shop::demoted()->whereIn('id', array_keys($scores))->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $key = fn (Shop $shop): array => [! in_array($shop->id, $demoted, true), $scores[$shop->id] + ($shop->trusted_at !== null ? self::TRUSTED_BOOST : 0), $shop->id];

        return $this->shops->publicQuery()->whereIn('id', array_keys($scores))->get()
            ->sort(fn (Shop $a, Shop $b): int => $key($b) <=> $key($a))->take($limit)->values();
    }
}
