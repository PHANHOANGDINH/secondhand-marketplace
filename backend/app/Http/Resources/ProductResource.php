<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Dữ liệu sản phẩm công khai. */
class ProductResource extends JsonResource
{
    /** The shop's area, when the query selected it. The name comes from config, not from another query. */
    private function area(): array
    {
        $shop = $this->shop->getAttributes();
        if (! array_key_exists('province_code', $shop)) {
            return [];
        }

        return ['province_code' => $shop['province_code'], 'province_name' => $shop['province_code'] === null ? null : config('provinces.list.'.$shop['province_code'])];
    }

    /** Present only when the shop was loaded through ProductQuery::related(), which computes them in the same query. */
    private function sellerStats(): array
    {
        $shop = $this->shop->getAttributes();
        if (! array_key_exists('rating_count', $shop)) {
            return [];
        }

        return [
            'rating_avg' => $shop['rating_avg'] === null ? null : round((float) $shop['rating_avg'], 2),
            'rating_count' => (int) $shop['rating_count'],
            'joined_at' => $this->shop->created_at?->toISOString(),
        ];
    }

    /** The shop's best running voucher, without its code: the seller decides who gets the code. */
    private function shopVoucher(): array
    {
        if (! $this->shop->relationLoaded('activeVouchers')) {
            return [];
        }
        $best = $this->shop->activeVouchers->sortBy([fn ($a, $b) => strcmp($a->type, $b->type), fn ($a, $b) => bccomp($b->value, $a->value, 2)])->first();

        return ['voucher' => $best ? ['type' => $best->type, 'value' => $best->value, 'min_order' => $best->min_order, 'max_discount' => $best->max_discount] : null];
    }

    /** Whole percent saved against the price before the discount, rounded down. */
    private function discountPercent(): ?int
    {
        if ($this->compare_at_price === null || bccomp($this->compare_at_price, $this->price, 2) <= 0) {
            return null;
        }

        return (int) bcdiv(bcmul(bcsub($this->compare_at_price, $this->price, 2), '100', 2), $this->compare_at_price, 0);
    }

    public function toArray(Request $request): array
    {
        return [
            'is_wishlisted' => (bool) ($this->resource->getAttributes()['is_wishlisted'] ?? false),
            'wishlisted_at' => $this->whenHas('wishlisted_at'),
            'reason_label' => $this->whenHas('reason_label'),
            'has_video' => $this->whenHas('has_video', fn (): bool => (bool) $this->has_video),
            'is_priority' => $this->whenHas('is_priority', fn (): bool => (bool) $this->is_priority),
            'is_highlighted' => $this->whenHas('is_highlighted', fn (): bool => (bool) $this->is_highlighted),
            'id' => (string) $this->id, 'name' => $this->name, 'slug' => $this->slug, 'description' => $this->description, 'price' => $this->price,
            'compare_at_price' => $this->compare_at_price, 'discount_percent' => $this->discountPercent(),
            'average_rating' => $this->whenHas('average_rating', fn () => $this->average_rating === null ? null : round((float) $this->average_rating, 2)),
            'review_count' => $this->whenHas('review_count', fn () => (int) $this->review_count),
            'stock_quantity' => $this->stock_quantity, 'condition' => $this->condition->value,
            'images' => ProductImageResource::collection($this->whenLoaded('images')),
            'primary_image' => $this->whenLoaded('images', fn () => ($primary = $this->images->firstWhere('is_primary', true)) ? new ProductImageResource($primary) : null),
            'shop' => $this->whenLoaded('shop', fn () => $this->shop ? ['id' => (string) $this->shop->id, 'name' => $this->shop->name, 'slug' => $this->shop->slug, 'logo_url' => $this->shop->logoUrl(), 'is_trusted' => $this->shop->trusted_at !== null, ...$this->mall(), ...$this->area(), ...$this->sellerStats(), ...$this->shopVoucher()] : null),
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => (string) $this->category->id, 'name' => $this->category->name, 'slug' => $this->category->slug] : null),
            'auction' => $this->whenLoaded('auctionClaim', fn () => $this->auctionClaim ? ['id' => (string) $this->auctionClaim->id, 'status' => $this->auctionClaim->status->value, 'current_price' => $this->auctionClaim->current_price, 'starts_at' => $this->auctionClaim->starts_at?->toISOString(), 'ends_at' => $this->auctionClaim->ends_at?->toISOString()] : null),
            'created_at' => $this->created_at?->toISOString(), 'published_at' => $this->published_at?->toISOString(),
        ];
    }

    /** Hạng Mall của gian hàng, chỉ khi truy vấn đã nạp mall_rank (không truy vấn thêm cho từng tin). */
    private function mall(): array
    {
        $tier = array_key_exists('mall_rank', $this->shop->getAttributes()) ? $this->shop->mallTier() : null;

        return ['is_pro' => $tier !== null, 'mall_tier' => $tier?->value];
    }
}
