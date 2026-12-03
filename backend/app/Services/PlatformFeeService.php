<?php

namespace App\Services;

use App\Enums\ShopStatus;
use App\Enums\UserStatus;
use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Hạn đóng phí sàn, nhắc nợ và khóa gian hàng quá hạn.
 *
 * When the platform fee must be paid, and what happens when it is not. The fee of the orders settled in a month
 * is due by the due day (10) of the next month, Vietnam time. Payments go to the oldest fees first. A shop that
 * still owes fees past their due day is suspended (fee_locked_at set); once the overdue fee is paid in full and an
 * administrator has confirmed it, the shop reopens by itself. Reminders are sent from the remind day (7).
 */
class PlatformFeeService
{
    public function __construct(private AuditService $audit) {}

    /** Ngày đến hạn trong tháng. */
    public static function dueDay(): int
    {
        return max(1, min(28, (int) config('commission.due_day')));
    }

    /** Đổi thời điểm sang giờ Việt Nam. */
    private static function local(?CarbonInterface $now = null): CarbonImmutable
    {
        return CarbonImmutable::instance($now ?? now())->setTimezone(SellerReportRange::TIMEZONE);
    }

    /**
     * Mốc thời gian: phí chốt trước mốc này là đã quá hạn.
     *
     * Fees settled before this moment (UTC, like the ledger) are past their due day.
     */
    public static function overdueCutoff(?CarbonInterface $now = null): CarbonImmutable
    {
        $local = self::local($now);
        $month = $local->startOfMonth();

        return ($local->day > self::dueDay() ? $month : $month->subMonthNoOverflow())->utc();
    }

    /**
     * Phí còn nợ của các đơn chốt trước một mốc.
     *
     * The fee still owed for orders settled before `$before`, after every fee payment so far.
     */
    public static function owedBefore(int $shopId, CarbonInterface $before): string
    {
        $row = SellerLedgerEntry::where('shop_id', $shopId)->selectRaw(
            "COALESCE(SUM(CASE WHEN type = 'ORDER' AND created_at < ? THEN commission ELSE 0 END), 0) AS due, COALESCE(SUM(CASE WHEN type = 'PAYMENT' AND amount > 0 THEN amount ELSE 0 END), 0) AS paid",
            [CarbonImmutable::instance($before)->utc()->format('Y-m-d H:i:s.u')],
        )->first();
        $owed = bcsub((string) $row->due, (string) $row->paid, 2);

        return bccomp($owed, '0', 2) > 0 ? $owed : '0.00';
    }

    /** Số phí đang quá hạn. */
    public static function overdue(int $shopId, ?CarbonInterface $now = null): string
    {
        return self::owedBefore($shopId, self::overdueCutoff($now));
    }

    /**
     * Ngày đến hạn kế tiếp và số tiền cần đóng.
     *
     * The next due date (Vietnam, YYYY-MM-DD) and what must be paid by then; null when nothing is owed.
     */
    public static function nextDue(int $shopId, string $fee, ?CarbonInterface $now = null): ?array
    {
        if (bccomp($fee, '0', 2) <= 0) {
            return null;
        }
        $month = self::local($now)->startOfMonth();
        if (self::local($now)->day <= self::dueDay()) {
            $owed = self::owedBefore($shopId, $month);
            if (bccomp($owed, '0', 2) > 0) {
                return ['date' => $month->setDay(self::dueDay())->toDateString(), 'amount' => $owed];
            }
        }

        return ['date' => $month->addMonthNoOverflow()->setDay(self::dueDay())->toDateString(), 'amount' => $fee];
    }

    /**
     * Tác vụ định kỳ: nhắc gian hàng sắp đến hạn, khóa gian hàng quá hạn.
     *
     * The scheduled run: suspends shops with an overdue fee, and between the remind day and the due day reminds
     * shops that still owe last month's fee (once a month). Shops already suspended are left alone.
     *
     * @return array{locked: int, reminded: int}
     */
    public function enforce(?CarbonInterface $now = null, int $limit = 500): array
    {
        $locked = 0;
        foreach ($this->activeOwing(self::overdueCutoff($now), $limit) as $shopId => $owed) {
            $locked += $this->lock($shopId, $now) ? 1 : 0;
        }
        $reminded = 0;
        $local = self::local($now);
        if ($local->day >= (int) config('commission.remind_day') && $local->day <= self::dueDay()) {
            foreach ($this->activeOwing($local->startOfMonth(), $limit) as $shopId => $owed) {
                $shop = Shop::find($shopId);
                $deadline = $local->startOfMonth()->setDay(self::dueDay())->format('d/m/Y');
                $reminded += $shop && $this->notify($shop, 'FEE_DUE', 'fee-due|'.$shop->id.'|'.$local->format('Y-m'),
                    "Gian hàng \"{$shop->name}\" còn ".self::money($owed)." phí sàn cần thanh toán trước hết ngày {$deadline}. Quá hạn gian hàng sẽ bị tạm khóa.") ? 1 : 0;
            }
        }

        return ['locked' => $locked, 'reminded' => $reminded];
    }

    /**
     * Mở lại gian hàng khi đã đóng đủ phí quá hạn.
     *
     * Reopens a shop suspended for an overdue fee once that fee is paid. Called after a fee payment is recorded,
     * inside its transaction, with the shop row locked.
     */
    public function releaseIfPaid(Shop $shop, ?User $actor): bool
    {
        if ($shop->status !== ShopStatus::SUSPENDED || $shop->fee_locked_at === null || bccomp(self::overdue($shop->id), '0', 2) > 0) {
            return false;
        }
        $owner = User::find($shop->owner_id);
        if (! $owner || $owner->status !== UserStatus::ACTIVE) {
            return false;
        }
        $reason = 'Đã thanh toán đủ phí sàn đến hạn.';
        $shop->forceFill(['status' => ShopStatus::ACTIVE, 'moderation_reason' => $reason, 'fee_locked_at' => null])->save();
        $this->audit->record($actor, 'shops', $shop->id, 'shop.fee_unlocked', ShopStatus::SUSPENDED->value, ShopStatus::ACTIVE->value, $reason);
        $this->notify($shop, 'FEE_UNLOCKED', 'fee-unlocked|'.$shop->id.'|'.now()->format('Y-m-d H:i:s.u'), "Sàn đã nhận đủ phí sàn đến hạn, gian hàng \"{$shop->name}\" đã được mở lại.");

        return true;
    }

    /**
     * Các gian hàng đang hoạt động còn nợ phí.
     *
     * @return array<int, string> shop id => fee owed for orders settled before `$before`, active shops only
     */
    private function activeOwing(CarbonInterface $before, int $limit): array
    {
        return SellerLedgerEntry::query()
            ->join('shops', 'shops.id', '=', 'seller_ledger_entries.shop_id')
            ->where('shops.status', ShopStatus::ACTIVE->value)->whereNull('shops.deleted_at')
            ->selectRaw("seller_ledger_entries.shop_id, SUM(CASE WHEN type = 'ORDER' AND seller_ledger_entries.created_at < ? THEN commission ELSE 0 END) - SUM(CASE WHEN type = 'PAYMENT' AND amount > 0 THEN amount ELSE 0 END) AS owed",
                [CarbonImmutable::instance($before)->utc()->format('Y-m-d H:i:s.u')])
            ->groupBy('seller_ledger_entries.shop_id')->havingRaw('owed > 0')->orderBy('seller_ledger_entries.shop_id')->limit($limit)
            ->pluck('owed', 'shop_id')->map(fn ($owed): string => bcadd((string) $owed, '0', 2))->all();
    }

    /** Khóa một gian hàng vì nợ phí quá hạn. */
    private function lock(int $shopId, ?CarbonInterface $now): bool
    {
        return DB::transaction(function () use ($shopId, $now): bool {
            $shop = Shop::whereKey($shopId)->lockForUpdate()->first();
            $owed = $shop ? self::overdue($shop->id, $now) : '0.00';
            if (! $shop || $shop->status !== ShopStatus::ACTIVE || bccomp($owed, '0', 2) <= 0) {
                return false;
            }
            $reason = 'Tạm khóa tự động: chưa thanh toán đủ phí sàn đã đến hạn (còn '.self::money($owed).').';
            $shop->forceFill(['status' => ShopStatus::SUSPENDED, 'moderation_reason' => $reason, 'fee_locked_at' => now()])->save();
            $this->audit->record(null, 'shops', $shop->id, 'shop.fee_locked', ShopStatus::ACTIVE->value, ShopStatus::SUSPENDED->value, $reason);
            // Resolved lazily, like ShopService: AuctionService depends on the shop services.
            app(AuctionService::class)->cancelForSuspendedShop(null, $shop, 'Gian hàng bị tạm khóa vì chưa thanh toán phí sàn');
            $this->notify($shop, 'FEE_LOCKED', 'fee-locked|'.$shop->id.'|'.$shop->fee_locked_at->format('Y-m-d H:i:s.u'),
                "Gian hàng \"{$shop->name}\" đã bị tạm khóa vì chưa thanh toán đủ phí sàn đến hạn (còn ".self::money($owed).'). Thanh toán qua mã QR ở trang Thu nhập; sàn xác nhận xong gian hàng sẽ tự mở lại.');

            return true;
        }, 3);
    }

    /** Định dạng số tiền kiểu Việt Nam. */
    public static function money(string $amount): string
    {
        return number_format((float) $amount, 0, ',', '.').' ₫';
    }

    /**
     * Gửi một thông báo cho chủ gian hàng, không gửi trùng.
     *
     * One notification to the shop owner (deduplicated by `$key`), broadcast after commit.
     */
    private function notify(Shop $shop, string $type, string $key, string $message): bool
    {
        $owner = User::find($shop->owner_id);
        if (! $owner) {
            return false;
        }
        $row = $owner->notifications()->firstOrCreate(['dedup_key' => hash('sha256', $key)], ['id' => (string) Str::uuid(), 'type' => $type, 'data' => ['type' => $type, 'message' => $message, 'target_route' => '/seller/finance']]);
        if ($row->wasRecentlyCreated) {
            $payload = (new NotificationResource($row))->resolve();
            DB::afterCommit(fn () => event(new NotificationCreated($owner->id, $payload)));
        }

        return $row->wasRecentlyCreated;
    }
}
