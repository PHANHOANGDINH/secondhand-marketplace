<?php

namespace App\Models;

use App\Enums\MallTier;
use App\Enums\ServicePackageType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dịch vụ đã mua đang chạy (hoặc đã xong) của một tin, hay của gian hàng với gói Pro.
 *
 * ACTIVE with a future starts_at waits its turn after the same service bought before. PAUSED: the shop is sanctioned,
 * the time left is kept (ListingBoostService::syncShop).
 */
class ListingBoost extends Model
{
    public const ACTIVE = 'ACTIVE';

    public const PAUSED = 'PAUSED';

    public const EXPIRED = 'EXPIRED';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['product_id', 'shop_id', 'service_package_id', 'service_purchase_id', 'type', 'mall_tier', 'starts_at', 'ends_at', 'remaining_bumps', 'bump_every_minutes', 'next_bump_at', 'status', 'paused_at'];

    protected function casts(): array
    {
        return ['type' => ServicePackageType::class, 'mall_tier' => MallTier::class, 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'next_bump_at' => 'datetime', 'paused_at' => 'datetime',
            'remaining_bumps' => 'integer', 'bump_every_minutes' => 'integer'];
    }

    /** Đang có hiệu lực ngay lúc này. */
    public function scopeRunning(Builder $query): Builder
    {
        $now = now()->format('Y-m-d H:i:s.u');

        return $query->where('listing_boosts.status', self::ACTIVE)->where('listing_boosts.starts_at', '<=', $now)
            ->where(fn (Builder $ends) => $ends->whereNull('listing_boosts.ends_at')->orWhere('listing_boosts.ends_at', '>', $now));
    }

    /**
     * Dịch vụ đã bắt đầu chưa (đã bắt đầu thì không hoàn tiền).
     *
     * A bump service has started once a bump was made; a timed one once its start time came while it was running (one
     * paused before its start has not). An ended one has.
     */
    public function started(): bool
    {
        if ($this->type === ServicePackageType::BUMP) {
            return $this->remaining_bumps < (int) ($this->purchase->snapshot['bump_count'] ?? 1);
        }

        return match ($this->status) {
            self::EXPIRED => true,
            self::PAUSED => $this->starts_at->lt($this->paused_at),
            default => $this->starts_at->lte(now()),
        };
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(ServicePurchase::class, 'service_purchase_id');
    }
}
