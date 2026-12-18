<?php

namespace App\Services;

use App\Enums\ReturnStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopSanctionType;
use App\Enums\ShopStatus;
use App\Enums\UserStatus;
use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\AuditLog;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopSanction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Hạng người bán và huy hiệu uy tín; phí sàn trừ dần vào ký quỹ.
 *
 * The scheduled side of the fee policy (config/marketplace.php). A personal seller pays nothing; once a month's
 * completed revenue (Vietnam time) reaches the threshold the shop becomes official: the fee applies to orders
 * completed after that and a deposit is required. The fee is never owed: each settled order's fee is taken from the
 * deposit at once (CommissionService::settleDue, ShopDepositService). A fee owed under the former rules (a COD fee
 * due monthly, with overdue steps) is taken from the deposit the same way, and those steps are lifted.
 */
class PlatformFeeService
{
    public function __construct(private AuditService $audit, private ShopDepositService $deposits) {}

    /** Ngưỡng doanh thu tháng để thành gian hàng chính thức. */
    public static function officialThreshold(): string
    {
        $threshold = (string) config('marketplace.official_shop_revenue_threshold');
        abort_unless(preg_match('/^\d{1,13}(\.\d{1,2})?$/D', $threshold) === 1 && bccomp($threshold, '0', 2) > 0, 500, 'Invalid official shop threshold.');

        return bcadd($threshold, '0', 2);
    }

    /** Đổi thời điểm sang giờ Việt Nam. */
    private static function local(?CarbonInterface $now = null): CarbonImmutable
    {
        return CarbonImmutable::instance($now ?? now())->setTimezone(SellerReportRange::TIMEZONE);
    }

    /**
     * Doanh thu các đơn hoàn tất trong tháng (giờ Việt Nam) của từng gian hàng.
     *
     * Items − the shop's own voucher − refunded returns, of the shop orders completed this month.
     *
     * @return array<int, string> shop id => revenue
     */
    public static function monthRevenue(?CarbonInterface $now = null, ?int $shopId = null): array
    {
        $local = self::local($now);
        $refunds = DB::table('return_requests')->join('order_items', 'order_items.id', '=', 'return_requests.order_item_id')
            ->where('return_requests.status', ReturnStatus::REFUNDED->value)->groupBy('order_items.shop_order_id')
            ->selectRaw('order_items.shop_order_id, SUM(return_requests.refund_amount) AS refunded');

        return DB::table('shop_orders')->leftJoinSub($refunds, 'r', 'r.shop_order_id', '=', 'shop_orders.id')
            ->where('shop_orders.status', ShopOrderStatus::COMPLETED->value)
            ->where('shop_orders.completed_at', '>=', $local->startOfMonth()->utc()->format('Y-m-d H:i:s.u'))
            ->where('shop_orders.completed_at', '<=', $local->utc()->format('Y-m-d H:i:s.u'))
            ->when($shopId !== null, fn ($query) => $query->where('shop_orders.shop_id', $shopId))
            ->groupBy('shop_orders.shop_id')
            ->selectRaw('shop_orders.shop_id, SUM(GREATEST(shop_orders.subtotal - shop_orders.discount_shop - COALESCE(r.refunded, 0), 0)) AS revenue')
            ->pluck('revenue', 'shop_id')->map(fn ($revenue): string => bcadd((string) $revenue, '0', 2))->all();
    }

    /**
     * Tác vụ định kỳ, chạy lại bao nhiêu lần cũng được.
     *
     * Lifts what the former fee processes left (listing blocks, hidden shops, fee locks, overdue steps), makes shops
     * official, takes any fee still owed from the deposit, stops shops whose deposit top-up is overdue from taking new
     * orders, settles closed shops' deposits, then refreshes the trusted badge.
     *
     * @return array<string, int>
     */
    public function enforce(?CarbonInterface $now = null, int $limit = 500): array
    {
        return ['released' => $this->releaseOldSteps($limit), 'official' => $this->promote($now, $limit), 'charged' => $this->chargeOwed($limit),
            'deposit_blocked' => $this->deposits->blockOverdue($now, $limit), 'refunds_due' => $this->deposits->settleClosed($now, $limit),
            'trusted' => $this->refreshTrust($now)];
    }

    /**
     * Gỡ các bậc của quy trình phí cũ.
     *
     * The former processes blocked listings, hid shops, suspended them, lowered their visibility or took COD away for
     * an unpaid fee; the fee is no longer owed, so none of that stays. Each shop is released once, with a reason and
     * an audit row.
     */
    private function releaseOldSteps(int $limit): int
    {
        $ids = Shop::withTrashed()->where(fn ($query) => $query->whereNotNull('fee_listing_blocked_at')->orWhereNotNull('fee_hidden_at')
            ->orWhereNotNull('fee_demoted_at')->orWhereNotNull('fee_cod_blocked_at')
            ->orWhere(fn ($query) => $query->where('status', ShopStatus::SUSPENDED)->whereNotNull('fee_locked_at')))->orderBy('id')->limit($limit)->pluck('id');
        $released = 0;
        foreach ($ids as $id) {
            $released += DB::transaction(function () use ($id): int {
                $shop = Shop::withTrashed()->whereKey($id)->lockForUpdate()->first();
                if (! $shop) {
                    return 0;
                }
                $reason = 'Phí sàn trừ dần vào ký quỹ, không còn nợ phí: gỡ mọi hạn chế vì nợ phí.';
                $restricted = $shop->fee_listing_blocked_at !== null || $shop->fee_hidden_at !== null || $shop->fee_demoted_at !== null || $shop->fee_cod_blocked_at !== null;
                $locked = $shop->status === ShopStatus::SUSPENDED && $shop->fee_locked_at !== null;
                $owner = User::find($shop->owner_id);
                $shop->forceFill(['fee_listing_blocked_at' => null, 'fee_hidden_at' => null, 'fee_demoted_at' => null, 'fee_cod_blocked_at' => null])->save();
                if ($restricted) {
                    $this->audit->record(null, 'shops', $shop->id, 'shop.fee_restrictions_lifted', $shop->status->value, $shop->status->value, $reason);
                }
                if ($locked && $owner && $owner->status === UserStatus::ACTIVE) {
                    $shop->forceFill(['status' => ShopStatus::ACTIVE, 'moderation_reason' => $reason, 'fee_locked_at' => null])->save();
                    $this->audit->record(null, 'shops', $shop->id, 'shop.fee_unlocked', ShopStatus::SUSPENDED->value, ShopStatus::ACTIVE->value, $reason);
                    $this->notify($shop, 'FEE_UNLOCKED', 'fee-policy-unlocked|'.$shop->id, "Gian hàng \"{$shop->name}\" đã được mở lại: phí sàn nay được trừ dần vào ký quỹ, không còn nợ phí.");
                }

                return $restricted || $locked ? 1 : 0;
            }, 3);
        }

        return $released;
    }

    /**
     * Nâng gian hàng cá nhân đạt ngưỡng doanh thu tháng thành gian hàng chính thức.
     *
     * The fee applies to orders completed from now on, taken from the deposit, which is due within the grace days.
     * Once official, a shop stays official.
     */
    private function promote(?CarbonInterface $now, int $limit): int
    {
        $threshold = self::officialThreshold();
        $candidates = Shop::where('status', ShopStatus::ACTIVE)->whereNull('official_at')->pluck('id')->all();
        $revenues = array_intersect_key(self::monthRevenue($now), array_flip($candidates));
        // Close to the threshold: one word from the assistant a month (AssistantNudgeService).
        foreach (array_filter($revenues, fn (string $revenue): bool => bccomp($revenue, $threshold, 2) < 0) as $id => $revenue) {
            app(AssistantNudgeService::class)->officialThreshold(Shop::findOrFail($id), $revenue, $threshold, self::local($now)->format('Y-m'));
        }
        $promoted = 0;
        foreach (array_slice(array_keys(array_filter($revenues, fn (string $revenue): bool => bccomp($revenue, $threshold, 2) >= 0), true), 0, $limit) as $id) {
            $promoted += DB::transaction(function () use ($id, $revenues, $now): int {
                $shop = Shop::whereKey($id)->lockForUpdate()->first();
                if (! $shop || $shop->official_at !== null || $shop->status !== ShopStatus::ACTIVE) {
                    return 0;
                }
                $shop->forceFill(['official_at' => $now ?? now()])->save();
                $reason = 'Doanh thu đơn hoàn tất trong tháng đạt '.self::money($revenues[$id]).'.';
                $this->audit->record(null, 'shops', $shop->id, 'shop.became_official', $shop->status->value, $shop->status->value, $reason);
                $rate = bcmul(CommissionService::rate(), '100', 2) + 0;
                $this->notify($shop, 'SHOP_OFFICIAL', 'shop-official|'.$shop->id,
                    "Chúc mừng! Gian hàng \"{$shop->name}\" đạt ".self::money(self::officialThreshold()).' doanh thu tháng và trở thành gian hàng chính thức. Vui lòng nộp '.self::money(ShopDepositService::minimum())." ký quỹ ở trang Thu nhập: phí sàn {$rate}% của mỗi đơn hoàn tất từ nay được trừ dần vào ký quỹ.");
                $this->deposits->requireTopUp($shop);

                return 1;
            }, 3);
        }

        return $promoted;
    }

    /**
     * Phí còn nợ theo quy tắc cũ: trừ vào ký quỹ như phí của đơn mới.
     *
     * A fee settled before the deposit took every fee (a COD fee due monthly) is taken from the deposit now, once
     * (the fee PAYMENT clears it). Returns how many shops were charged.
     */
    private function chargeOwed(int $limit): int
    {
        $ids = SellerLedgerEntry::query()->select('shop_id')->selectRaw(CommissionService::FEE_SQL.' AS fee')->groupBy('shop_id')
            ->havingRaw('fee > 0')->orderBy('shop_id')->limit($limit)->pluck('shop_id');
        $charged = 0;
        foreach ($ids as $id) {
            $charged += DB::transaction(function () use ($id): int {
                $shop = Shop::withTrashed()->whereKey($id)->lockForUpdate()->first();
                $fee = $shop ? CommissionService::position($shop->id)['fee'] : '0.00';
                if (bccomp($fee, '0', 2) <= 0) {
                    return 0;
                }
                $this->deposits->charge($shop, $fee, 'PHI-CU-'.now()->format('YmdHisu'), 'Phí sàn còn nợ theo cách tính cũ, trừ vào ký quỹ.');

                return 1;
            }, 3);
        }

        return $charged;
    }

    /**
     * Cập nhật huy hiệu "Gian hàng uy tín".
     *
     * A shop is trusted when it is active, has been open for the last N months, takes orders, and in those months
     * never let a deposit top-up go overdue; "Gỡ huy hiệu uy tín" removes it while in force. Returns how many shops
     * are trusted.
     */
    public function refreshTrust(?CarbonInterface $now = null): int
    {
        $months = max(1, (int) config('marketplace.trusted_shop_periods'));
        $since = CarbonImmutable::instance($now ?? now())->subMonthsNoOverflow($months)->utc()->format('Y-m-d H:i:s.u');
        $late = AuditLog::where('entity_type', 'shops')->whereIn('action', [ShopDepositService::BLOCKED_ACTION, 'shop.deposit_cod_blocked'])
            ->where('created_at', '>=', $since)->select('entity_id');
        $trusted = Shop::where('status', ShopStatus::ACTIVE)->where('created_at', '<', $since)->whereNull('deposit_cod_blocked_at')
            ->whereNotIn('id', $late)
            // "Gỡ huy hiệu uy tín": no badge while the sanction is in force.
            ->whereNotIn('id', ShopSanction::inForce()->where('type', ShopSanctionType::REMOVE_BADGE->value)->select('shop_id'))->pluck('id');
        Shop::withTrashed()->whereNotNull('trusted_at')->whereNotIn('id', $trusted->all())->update(['trusted_at' => null]);
        Shop::whereIn('id', $trusted->all())->whereNull('trusted_at')->update(['trusted_at' => now()]);

        return $trusted->count();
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
