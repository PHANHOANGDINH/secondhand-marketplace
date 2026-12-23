<?php

namespace App\Services;

use App\Enums\MallTier;
use App\Enums\ProductStatus;
use App\Enums\ProductVideoStatus;
use App\Enums\ReviewStatus;
use App\Enums\ServicePackageType;
use App\Models\ListingBoost;
use App\Models\Product;
use App\Models\Shop;
use App\Models\ShopReview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Câu truy vấn tìm kiếm và lọc sản phẩm. */
class ProductQuery
{
    public function __construct(private CategoryService $categories, private ShopService $shops) {}

    /** Các sản phẩm được hiển thị công khai: còn hàng, gian hàng và danh mục đang hoạt động. */
    public function publicVisible(): Builder
    {
        return Product::where('status', ProductStatus::ACTIVE)->where('stock_quantity', '>', 0)
            ->whereIn('shop_id', $this->shops->publicQuery()->select('id'))
            ->whereIn('category_id', $this->categories->publicQuery()->select('id'));
    }

    /** Nạp kèm gian hàng, danh mục, ảnh, đánh giá, phiên đấu giá. */
    public function related(Builder $query): Builder
    {
        $user = request()->user('sanctum');
        if ($user) {
            $query->withExists(['wishlistEntries as is_wishlisted' => fn (Builder $rows) => $rows->where('user_id', $user->id)]);
        }

        // Paid visibility is always labelled on the card ("Ưu tiên", "Nổi bật", "Mall Đồng/Bạc/Vàng").
        $query->withExists(['videos as has_video' => $this->publicVideos(), 'boosts as is_priority' => $this->running(ServicePackageType::PRIORITY), 'boosts as is_highlighted' => $this->running(ServicePackageType::HIGHLIGHT)]);

        return ReviewService::withSummary($query)->with(['auctionClaim:id,product_id,status,current_price,starts_at,ends_at', 'shop' => fn (BelongsTo $q) => $this->sellerStats($q->withTrashed()->select('id', 'name', 'slug', 'logo_path', 'owner_id', 'status', 'deleted_at', 'created_at', 'province_code', 'trusted_at')->withMallRank())->with('activeVouchers:id,shop_id,type,value,min_order,max_discount'), 'category:id,name,slug', 'images' => fn (HasMany $q) => $q->orderBy('sort_order')->orderBy('id')]);
    }

    /**
     * Chỉ lấy sản phẩm của gian hàng trong một tỉnh, thành phố.
     *
     * Limits products to shops located in one province (config/provinces.php code).
     */
    public function inProvince(Builder $query, string $code): Builder
    {
        return $query->whereIn('shop_id', Shop::query()->where('province_code', $code)->select('id'));
    }

    /**
     * Thêm điểm đánh giá của gian hàng.
     *
     * Seller-card figures for the eager-loaded shop: its published shop ratings, as two subselects.
     */
    private function sellerStats(BelongsTo $shops): BelongsTo
    {
        $reviews = fn (string $aggregate) => ShopReview::query()->selectRaw($aggregate)
            ->whereColumn('shop_reviews.shop_id', 'shops.id')->where('shop_reviews.status', ReviewStatus::PUBLISHED);

        return $shops->addSelect(['rating_count' => $reviews('COUNT(*)'), 'rating_avg' => $reviews('AVG(shop_reviews.rating)')]);
    }

    /**
     * Điều kiện "có video" hiển thị công khai.
     *
     * One definition of "has a video": shared by the has_video filter and the has_video flag.
     */
    private function publicVideos(): \Closure
    {
        return fn (Builder $videos) => $videos->where('status', ProductVideoStatus::Ready);
    }

    /** Điều kiện "dịch vụ này của tin đang chạy". */
    private function running(ServicePackageType $type): \Closure
    {
        return fn (Builder $boosts) => $boosts->running()->where('listing_boosts.type', $type->value);
    }

    /**
     * Áp dụng từ khóa, bộ lọc và cách sắp xếp.
     *
     * `$placed` (the public list and search): listings with a running priority service come first, among those that
     * match the filters; then, unless another order was asked for, Mall Vàng and Mall Bạc shops' listings, then by when
     * the listing was last renewed: a bump
     * renews it as if posted at that moment (COALESCE(bumped_at, created_at)), so newer listings pass it again.
     */
    public function apply(Builder $query, array $filters, bool $descendants = false, bool $placed = false): Builder
    {
        if (($keyword = $filters['q'] ?? $filters['search'] ?? $filters['keyword'] ?? null) !== null && $keyword !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword).'%';
            $query->where(function (Builder $q) use ($pattern, $descendants): void {
                $q->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])->orWhereRaw("description LIKE ? ESCAPE '!'", [$pattern]);
                if ($descendants) {
                    $q->orWhereHas('category', fn (Builder $related) => $related->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]))
                        ->orWhereHas('shop', fn (Builder $related) => $related->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]));
                }
            });
        }
        foreach (['status', 'condition'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['province'])) {
            $this->inProvince($query, $filters['province']);
        }
        if (isset($filters['shop'])) {
            $query->where('shop_id', $filters['shop']);
        }
        if (! empty($filters['mall'])) {
            $query->whereIn('products.shop_id', ListingBoost::running()->where('listing_boosts.type', ServicePackageType::PRO_SHOP->value)->select('listing_boosts.shop_id'));
        }
        if (! empty($filters['trusted'])) {
            $query->whereIn('products.shop_id', Shop::whereNotNull('trusted_at')->select('id'));
        }
        if (isset($filters['category'])) {
            $ids = [(int) $filters['category']];
            $parents = $ids;
            if ($descendants) {
                for ($level = 0; $level < 2; $level++) {
                    $parents = $this->categories->publicQuery()->whereIn('parent_id', $parents)->pluck('id')->all();
                    $ids = [...$ids, ...$parents];
                }
            }
            $query->whereIn('category_id', $ids);
        }
        if (isset($filters['min_price'])) {
            $query->where('price', '>=', $filters['min_price']);
        }
        if (isset($filters['max_price'])) {
            $query->where('price', '<=', $filters['max_price']);
        }
        if ($descendants && isset($filters['has_video'])) {
            $query->has('videos', (bool) $filters['has_video'] ? '>=' : '<', 1, 'and', $this->publicVideos());
        }
        if ($descendants && isset($filters['sale_type'])) {
            if ($filters['sale_type'] === 'auction') {
                $query->whereHas('auctionClaim');
            } else {
                $query->whereDoesntHave('auctionClaim');
            }
        }
        $query = $this->related($query);
        $sort = $filters['sort'] ?? 'newest';
        if ($placed) {
            $query->orderByDesc('is_priority');
        }
        if ($descendants && $sort === 'relevance' && $keyword !== null && $keyword !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword);
            $query->orderByRaw("CASE WHEN name = ? THEN 0 WHEN name LIKE ? ESCAPE '!' THEN 1 WHEN name LIKE ? ESCAPE '!' THEN 2 ELSE 3 END", [$keyword, $escaped.'%', '%'.$escaped.'%']);
        }
        if ($placed && in_array($sort, ['newest', 'relevance'], true)) {
            // Mall Vàng, then Mall Bạc, above other shops; then by last renewal.
            $now = now()->format('Y-m-d H:i:s.u');
            $query->orderByRaw('(SELECT COALESCE(MAX('.MallTier::listingRankSql('lb.mall_tier').'), 0) FROM listing_boosts lb WHERE lb.shop_id = products.shop_id'
                ." AND lb.type = 'PRO_SHOP' AND lb.status = ? AND lb.starts_at <= ? AND (lb.ends_at IS NULL OR lb.ends_at > ?)) DESC", [ListingBoost::ACTIVE, $now, $now])
                ->orderByRaw('COALESCE(products.bumped_at, products.created_at) DESC');
        }
        match ($sort) {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'rating' => $query->orderByDesc('average_rating')->orderByDesc('review_count')->orderByDesc('id'),
            'price_asc' => $query->orderBy('price')->orderBy('id'),
            'price_desc' => $query->orderByDesc('price')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        return $query;
    }
}
