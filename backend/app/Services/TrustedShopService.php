<?php

namespace App\Services;

use App\Enums\ReviewStatus;
use App\Enums\ShopAppealStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopSanctionType;
use App\Enums\ShopStatus;
use App\Models\Shop;
use App\Models\ShopAppeal;
use App\Models\ShopOrder;
use App\Models\ShopReview;
use App\Models\ShopSanction;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Huy hiệu "Gian hàng uy tín": xét theo đơn hoàn tất, đánh giá, thời gian hoạt động và chế tài (config/marketplace.php).
 *
 * A shop is trusted when it is active, has been open long enough, has enough completed orders, a high enough average
 * over enough published shop reviews, and no sanction in the last N days. Refreshed every hour; "Gỡ huy hiệu uy tín"
 * takes the badge away at once (ShopSanctionService). Nothing here depends on money paid to the platform.
 */
class TrustedShopService
{
    /**
     * Điều kiện đang áp dụng.
     *
     * @return array{orders: int, rating: string, reviews: int, open_days: int, clean_days: int}
     */
    public static function criteria(): array
    {
        $config = config('marketplace.trusted_shop');

        return ['orders' => (int) $config['orders'], 'rating' => bcadd((string) $config['rating'], '0', 1), 'reviews' => (int) $config['reviews'],
            'open_days' => (int) $config['open_days'], 'clean_days' => (int) $config['clean_days']];
    }

    /** Cập nhật huy hiệu của mọi gian hàng; trả về số gian hàng đang có huy hiệu. */
    public function refresh(?CarbonInterface $now = null): int
    {
        $now = CarbonImmutable::instance($now ?? now());
        $criteria = self::criteria();
        $trusted = Shop::where('status', ShopStatus::ACTIVE)->where('created_at', '<=', $now->subDays($criteria['open_days'])->format('Y-m-d H:i:s.u'))
            ->whereIn('id', ShopOrder::query()->select('shop_id')->where('status', ShopOrderStatus::COMPLETED)->groupBy('shop_id')->havingRaw('COUNT(*) >= ?', [$criteria['orders']]))
            ->whereIn('id', ShopReview::query()->select('shop_id')->where('status', ReviewStatus::PUBLISHED)->groupBy('shop_id')->havingRaw('COUNT(*) >= ? AND AVG(rating) >= ?', [$criteria['reviews'], $criteria['rating']]))
            ->whereNotIn('id', $this->sanctioned($now->subDays($criteria['clean_days'])->format('Y-m-d H:i:s.u')))->pluck('id')->all();
        Shop::withTrashed()->whereNotNull('trusted_at')->whereNotIn('id', $trusted)->update(['trusted_at' => null]);
        Shop::whereIn('id', $trusted)->whereNull('trusted_at')->update(['trusted_at' => $now->format('Y-m-d H:i:s.u')]);

        return count($trusted);
    }

    /**
     * Gian hàng có chế tài kể từ một thời điểm.
     *
     * A warning counts from the day it was given, any other sanction for as long as it was in force. One overturned by
     * an approved appeal does not count.
     */
    private function sanctioned(string $since)
    {
        return ShopSanction::query()->select('shop_id')
            ->whereNotIn('id', ShopAppeal::query()->select('sanction_id')->whereNotNull('sanction_id')->where('status', ShopAppealStatus::APPROVED))
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('type', ShopSanctionType::WARNING)->where('starts_at', '>=', $since))
                ->orWhere(fn ($q) => $q->where('type', '!=', ShopSanctionType::WARNING)->whereRaw('COALESCE(lifted_at, ends_at, ?) >= ?', ['9999-12-31', $since])));
    }
}
