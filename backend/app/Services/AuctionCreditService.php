<?php

namespace App\Services;

use App\Models\Auction;
use App\Models\AuctionCredit;
use App\Models\ServicePurchase;
use App\Models\Shop;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Lượt mở phiên đấu giá: mỗi tháng 1 lượt miễn phí (gian hàng Mall Bạc thêm 1, Mall Vàng thêm 3), muốn mở thêm thì
 * mua lượt (gói loại AUCTION).
 *
 * Free credits of a month are FREE rows, one per slot (0, 1, …); how many a month gives is read when one is taken, from
 * the shop's Mall tier at that moment. The free credits of a month are used first, then the bought credit that expires soonest. A month is a calendar month in
 * Vietnam time and is not carried over. An auction cancelled before it opened gives its credit back. Every method runs
 * inside the caller's transaction with the shop row locked when credits are taken, so credits of one shop are never
 * taken twice; credits are locked after the auction (user -> shop -> categories -> product -> auction -> credits).
 */
class AuctionCreditService
{
    public const FREE_PER_MONTH = 1;

    /** Lượt miễn phí của tháng: 1, cộng lượt thêm của hạng Mall đang chạy. */
    public static function freePerMonth(Shop $shop): int
    {
        return self::FREE_PER_MONTH + ($shop->mallTier()?->extraAuctions() ?? 0);
    }

    public function __construct(private AuditService $audit) {}

    public static function month(): string
    {
        return now()->setTimezone(SellerReportRange::TIMEZONE)->format('Y-m');
    }

    /**
     * Lượt còn lại của gian hàng.
     *
     * @return array{month: string, free_left: int, paid_left: int, paid_expires_at: ?string}
     */
    public function summary(Shop $shop): array
    {
        $month = self::month();
        $freeUsed = AuctionCredit::where('shop_id', $shop->id)->where('kind', AuctionCredit::FREE)->where('month', $month)->whereNotNull('auction_id')->count();
        $paid = $this->usable($shop->id)->get(['id', 'expires_at']);

        return ['month' => $month, 'free_left' => max(0, self::freePerMonth($shop) - $freeUsed), 'paid_left' => $paid->count(),
            'paid_expires_at' => $paid->first()?->expires_at?->toISOString()];
    }

    /**
     * Dùng một lượt cho phiên vừa tạo; 409 khi hết lượt.
     */
    public function take(User $actor, Shop $shop, Auction $auction): AuctionCredit
    {
        $month = self::month();
        $free = AuctionCredit::where('shop_id', $shop->id)->where('kind', AuctionCredit::FREE)->where('month', $month)->orderBy('slot')->lockForUpdate()->get();
        // A free slot given back first, then a new slot while the month allows more, then a bought credit.
        $credit = $free->first(fn (AuctionCredit $row): bool => $row->auction_id === null)
            ?? ($free->count() < self::freePerMonth($shop)
                ? new AuctionCredit(['shop_id' => $shop->id, 'kind' => AuctionCredit::FREE, 'month' => $month, 'slot' => (int) ($free->max('slot') ?? -1) + 1])
                : $this->usable($shop->id)->lockForUpdate()->first());
        abort_if($credit === null, 409, 'Bạn đã dùng lượt mở phiên miễn phí của tháng này. Hãy mua thêm lượt để mở phiên khác.');
        $credit->forceFill(['auction_id' => $auction->id, 'used_at' => now()])->save();
        $this->audit->record($actor, 'auction_credits', $credit->id, 'auction_credit.used', null, $credit->kind, 'auction '.$auction->id.($credit->month ? ' '.$credit->month : ''));

        return $credit;
    }

    /**
     * Phiên bị hủy trước giờ mở: trả lại lượt đã dùng (lượt mua thêm vẫn giữ hạn cũ).
     */
    public function release(?User $actor, Auction $auction): void
    {
        $credit = AuctionCredit::where('auction_id', $auction->id)->lockForUpdate()->first();
        if ($credit === null) {
            return;
        }
        $credit->forceFill(['auction_id' => null, 'used_at' => null])->save();
        $this->audit->record($actor, 'auction_credits', $credit->id, 'auction_credit.released', $credit->kind, $credit->kind, 'auction '.$auction->id.' cancelled before it opened');
    }

    /** Lượt mua thêm đã thanh toán: dùng được trong duration_days của gói lúc mua. */
    public function grant(ServicePurchase $purchase): AuctionCredit
    {
        $days = max(1, (int) ($purchase->snapshot['duration_days'] ?? 30));

        return AuctionCredit::create(['shop_id' => $purchase->shop_id, 'kind' => AuctionCredit::PAID, 'service_purchase_id' => $purchase->id,
            'expires_at' => CarbonImmutable::now()->addDays($days)]);
    }

    /** Lượt mua thêm bị hoàn tiền: không dùng được nữa. */
    public function revoke(?User $actor, AuctionCredit $credit): void
    {
        if ($credit->revoked_at !== null) {
            return;
        }
        $credit->forceFill(['revoked_at' => now()])->save();
        $this->audit->record($actor, 'auction_credits', $credit->id, 'auction_credit.revoked', AuctionCredit::PAID, 'REVOKED', 'purchase '.$credit->service_purchase_id.' refunded');
    }

    /** Lượt mua thêm còn dùng được, hạn gần nhất trước. */
    private function usable(int $shopId)
    {
        return AuctionCredit::where('shop_id', $shopId)->where('kind', AuctionCredit::PAID)->whereNull('auction_id')->whereNull('revoked_at')
            ->where('expires_at', '>', now()->format('Y-m-d H:i:s.u'))->orderBy('expires_at')->orderBy('id');
    }
}
