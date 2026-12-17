<?php

namespace App\Services;

use App\Enums\ReturnStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopSanctionType;
use App\Enums\ShopStatus;
use App\Enums\UserStatus;
use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopSanction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Hạng người bán, hạn đóng phí sàn, cấn trừ, các bậc quá hạn và huy hiệu uy tín.
 *
 * The scheduled side of the fee policy (config/marketplace.php). A personal seller pays nothing; once a month's
 * completed revenue (Vietnam time) reaches the threshold the shop becomes official: the fee applies to orders
 * completed after that, and a deposit is required (ShopDepositService). Only fees still owed count (COD orders).
 * The fee of the orders settled in a month is due by the due day (10) of the next month; on the due day it is
 * offset first against the deposit, then against ZaloPay money not yet paid out. Payments go to the oldest fees
 * first. Counting from the day after the due day of the oldest unpaid fee: reminded, lower visibility and no trusted
 * badge, then ZaloPay orders only. An unpaid fee never locks a shop; once the overdue fee is paid every step lifts.
 */
class PlatformFeeService
{
    public const REMIND = 'remind';

    public const DEMOTE = 'demote';

    public const ZALOPAY_ONLY = 'zalopay_only';

    /** Phí còn nợ của một dòng sổ cái (đơn ZaloPay đã trừ phí thì không nợ). */
    private const OWED_FEE_SQL = "type = 'ORDER' AND fee_withheld = 0";

    public function __construct(private AuditService $audit, private ShopDepositService $deposits) {}

    /**
     * Số ngày quá hạn của từng bậc xử lý.
     *
     * @return array{remind: int, demote: int, zalopay_only: int}
     */
    public static function steps(): array
    {
        $days = array_map('trim', explode(',', (string) config('marketplace.fee_overdue_steps')));
        $valid = count($days) === 3 && array_filter($days, fn (string $day): bool => preg_match('/^\d{1,3}$/D', $day) === 1) === $days;
        $days = array_map('intval', $days);
        abort_unless($valid && $days === array_values(array_unique($days)) && $days === array_values(collect($days)->sort()->all()), 500, 'Invalid overdue steps.');

        return array_combine([self::REMIND, self::DEMOTE, self::ZALOPAY_ONLY], $days);
    }

    /** Ngưỡng doanh thu tháng để thành gian hàng chính thức. */
    public static function officialThreshold(): string
    {
        $threshold = (string) config('marketplace.official_shop_revenue_threshold');
        abort_unless(preg_match('/^\d{1,13}(\.\d{1,2})?$/D', $threshold) === 1 && bccomp($threshold, '0', 2) > 0, 500, 'Invalid official shop threshold.');

        return bcadd($threshold, '0', 2);
    }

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
     * Mốc thời gian: phí chốt trước mốc này đã đến hạn (kể cả trong ngày đến hạn), được cấn trừ.
     *
     * Fees settled before this moment are due today or earlier: from the due day on, the previous month's fee.
     */
    public static function dueCutoff(?CarbonInterface $now = null): CarbonImmutable
    {
        $local = self::local($now);
        $month = $local->startOfMonth();

        return ($local->day >= self::dueDay() ? $month : $month->subMonthNoOverflow())->utc();
    }

    /**
     * Ngày bắt đầu quá hạn của khoản phí cũ nhất chưa đóng.
     *
     * The first overdue day (Vietnam, start of day) of the oldest fee not yet paid, payments applied to the oldest
     * fees first; null when every fee is paid.
     */
    public static function overdueSince(int $shopId): ?CarbonImmutable
    {
        $paid = (string) SellerLedgerEntry::where('shop_id', $shopId)->where('type', SellerLedgerEntry::PAYMENT)->where('amount', '>', 0)->sum('amount');
        $months = SellerLedgerEntry::where('shop_id', $shopId)->whereRaw(self::OWED_FEE_SQL)
            ->selectRaw("DATE_FORMAT(DATE_ADD(created_at, INTERVAL 7 HOUR), '%Y-%m') AS period, SUM(commission) AS fee")
            ->groupBy('period')->orderBy('period')->pluck('fee', 'period');
        $total = '0.00';
        foreach ($months as $period => $fee) {
            $total = bcadd($total, (string) $fee, 2);
            if (bccomp($total, $paid, 2) > 0) {
                return CarbonImmutable::createFromFormat('!Y-m', (string) $period, SellerReportRange::TIMEZONE)->addMonthNoOverflow()->setDay(self::dueDay())->addDay();
            }
        }

        return null;
    }

    /** Số ngày đã quá hạn (0 = ngày đầu tiên quá hạn), null khi chưa quá hạn. */
    public static function overdueDays(int $shopId, ?CarbonInterface $now = null): ?int
    {
        $since = self::overdueSince($shopId);
        $local = self::local($now);

        return $since === null || $local->lessThan($since) ? null : (int) floor($since->diffInDays($local));
    }

    /**
     * Phí còn nợ của các đơn chốt trước một mốc.
     *
     * The fee still owed for orders settled before `$before`, after every fee payment so far.
     */
    public static function owedBefore(int $shopId, CarbonInterface $before): string
    {
        $row = SellerLedgerEntry::where('shop_id', $shopId)->selectRaw(
            'COALESCE(SUM(CASE WHEN '.self::OWED_FEE_SQL." AND created_at < ? THEN commission ELSE 0 END), 0) AS due, COALESCE(SUM(CASE WHEN type = 'PAYMENT' AND amount > 0 THEN amount ELSE 0 END), 0) AS paid",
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
     * Tác vụ định kỳ, chạy lại bao nhiêu lần cũng được.
     *
     * Lifts what the previous fee process left (listing blocks, hidden shops, fee locks), makes shops official,
     * offsets due fees, reminds before the due day (once a month), applies each overdue step once, switches shops
     * whose deposit is overdue to ZaloPay only, settles closed shops' deposits, then refreshes the trusted badge.
     *
     * @return array<string, int>
     */
    public function enforce(?CarbonInterface $now = null, int $limit = 500): array
    {
        $result = ['released' => $this->releaseOldSteps($limit), 'official' => $this->promote($now, $limit), 'offset' => $this->offsetDue($now, $limit),
            'reminded' => 0, 'demoted' => 0, 'zalopay_only' => 0];
        foreach (array_keys($this->activeOwing(self::overdueCutoff($now), $limit)) as $shopId) {
            foreach ($this->escalate($shopId, $now) as $step) {
                $result[[self::REMIND => 'reminded', self::DEMOTE => 'demoted', self::ZALOPAY_ONLY => 'zalopay_only'][$step]]++;
            }
        }
        $local = self::local($now);
        if ($local->day >= (int) config('commission.remind_day') && $local->day <= self::dueDay()) {
            foreach ($this->activeOwing($local->startOfMonth(), $limit) as $shopId => $owed) {
                $shop = Shop::find($shopId);
                // Only the fee falling due now (an overdue one has its own steps), less what the deposit and the
                // ZaloPay money not yet paid out will cover on the due day.
                $owed = $shop ? bcsub($owed, self::overdue($shop->id, $now), 2) : '0.00';
                $cover = $shop ? bcadd(ShopDepositService::balance($shop->id), CommissionService::position($shop->id)['payout'], 2) : '0.00';
                $owed = bccomp($owed, '0', 2) > 0 ? bcsub($owed, self::lesser($owed, $cover), 2) : '0.00';
                if (bccomp($owed, '0', 2) <= 0) {
                    continue;
                }
                $deadline = $local->startOfMonth()->setDay(self::dueDay())->format('d/m/Y');
                if ($this->notify($shop, 'FEE_DUE', 'fee-due|'.$shop->id.'|'.$local->format('Y-m'),
                    "Gian hàng \"{$shop->name}\" còn ".self::money($owed)." phí sàn cần thanh toán trước hết ngày {$deadline}. Quá hạn gian hàng sẽ bị giảm hiển thị, sau đó chỉ nhận đơn ZaloPay; gian hàng không bị khóa.")) {
                    $result['reminded']++;
                    app(AssistantNudgeService::class)->feeDue($shop, $owed, $deadline, $local->format('Y-m'));
                }
            }
        }
        $result['deposit_blocked'] = $this->deposits->blockOverdue($now, $limit);
        $result['refunds_due'] = $this->deposits->settleClosed($now, $limit);
        $result['trusted'] = $this->refreshTrust($now);

        return $result;
    }

    /**
     * Gỡ các bậc của quy trình phí cũ.
     *
     * The former process blocked listings, hid shops and suspended them for an unpaid fee; an unpaid fee no longer
     * does any of that. Each shop is released once, with a reason and an audit row.
     */
    private function releaseOldSteps(int $limit): int
    {
        $ids = Shop::withTrashed()->where(fn ($query) => $query->whereNotNull('fee_listing_blocked_at')->orWhereNotNull('fee_hidden_at')
            ->orWhere(fn ($query) => $query->where('status', ShopStatus::SUSPENDED)->whereNotNull('fee_locked_at')))->orderBy('id')->limit($limit)->pluck('id');
        $released = 0;
        foreach ($ids as $id) {
            $released += DB::transaction(function () use ($id): int {
                $shop = Shop::withTrashed()->whereKey($id)->lockForUpdate()->first();
                if (! $shop) {
                    return 0;
                }
                $reason = 'Nợ phí sàn không còn dẫn tới chặn đăng tin, ẩn hay khóa gian hàng.';
                $restricted = $shop->fee_listing_blocked_at !== null || $shop->fee_hidden_at !== null;
                $locked = $shop->status === ShopStatus::SUSPENDED && $shop->fee_locked_at !== null;
                $owner = User::find($shop->owner_id);
                $shop->forceFill(['fee_listing_blocked_at' => null, 'fee_hidden_at' => null])->save();
                if ($restricted) {
                    $this->audit->record(null, 'shops', $shop->id, 'shop.fee_restrictions_lifted', $shop->status->value, $shop->status->value, $reason);
                }
                if ($locked && $owner && $owner->status === UserStatus::ACTIVE) {
                    $shop->forceFill(['status' => ShopStatus::ACTIVE, 'moderation_reason' => $reason, 'fee_locked_at' => null])->save();
                    $this->audit->record(null, 'shops', $shop->id, 'shop.fee_unlocked', ShopStatus::SUSPENDED->value, ShopStatus::ACTIVE->value, $reason);
                    $this->notify($shop, 'FEE_UNLOCKED', 'fee-policy-unlocked|'.$shop->id, "Gian hàng \"{$shop->name}\" đã được mở lại: nợ phí sàn không còn dẫn tới khóa gian hàng. Phí còn nợ vẫn cần thanh toán ở trang Thu nhập.");
                }

                return $restricted || $locked ? 1 : 0;
            }, 3);
        }

        return $released;
    }

    /**
     * Nâng gian hàng cá nhân đạt ngưỡng doanh thu tháng thành gian hàng chính thức.
     *
     * The fee applies to orders completed from now on; the first months after becoming official are free. The
     * deposit is due within the grace days. Once official, a shop stays official.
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
                $months = max(0, (int) config('marketplace.fee_new_shop_free_months'));
                $rate = bcmul(CommissionService::rate(), '100', 2) + 0;
                $this->notify($shop, 'SHOP_OFFICIAL', 'shop-official|'.$shop->id,
                    "Chúc mừng! Gian hàng \"{$shop->name}\" đạt ".self::money(self::officialThreshold())." doanh thu tháng và trở thành gian hàng chính thức. Phí sàn {$rate}% áp cho đơn hoàn tất từ nay".($months > 0 ? ", miễn phí {$months} tháng đầu" : '').'. Vui lòng nộp ký quỹ ở trang Thu nhập.');
                $this->deposits->requireTopUp($shop);

                return 1;
            }, 3);
        }

        return $promoted;
    }

    /**
     * Cấn trừ phí đến hạn: trước vào ký quỹ, sau vào tiền đơn ZaloPay sàn chưa chuyển.
     *
     * On and after the due day. Against ZaloPay money: two PAYMENT rows of the same amount, the fee paid (+) and the
     * payout made (−), no money moved. Returns how many shops were offset.
     */
    public function offsetDue(?CarbonInterface $now = null, int $limit = 500): int
    {
        $cutoff = self::dueCutoff($now);
        $deposits = DB::table('shop_deposit_entries')->groupBy('shop_id')->selectRaw('shop_id, SUM(amount) AS deposit');
        $shopIds = SellerLedgerEntry::query()->leftJoinSub($deposits, 'd', 'd.shop_id', '=', 'seller_ledger_entries.shop_id')->select('seller_ledger_entries.shop_id')
            ->selectRaw('SUM(CASE WHEN '.self::OWED_FEE_SQL." AND created_at < ? THEN commission ELSE 0 END) - SUM(CASE WHEN type = 'PAYMENT' AND amount > 0 THEN amount ELSE 0 END) AS owed, ".CommissionService::PAYOUT_SQL.' AS payout, MAX(COALESCE(d.deposit, 0)) AS deposit', [$cutoff->format('Y-m-d H:i:s.u')])
            ->groupBy('seller_ledger_entries.shop_id')->havingRaw('owed > 0 AND (payout > 0 OR deposit > 0)')->orderBy('seller_ledger_entries.shop_id')->limit($limit)->pluck('shop_id');
        $offset = 0;
        foreach ($shopIds as $shopId) {
            $offset += DB::transaction(function () use ($shopId, $cutoff, $now): int {
                $shop = Shop::withTrashed()->whereKey($shopId)->lockForUpdate()->first();
                $owed = $shop ? self::owedBefore($shop->id, $cutoff) : '0.00';
                if (bccomp($owed, '0', 2) <= 0) {
                    return 0;
                }
                $local = self::local($now);
                $done = $this->deposits->offset($shop, $owed, 'CAN-TRU-KQ-'.$local->format('YmdHisu'), 'Cấn trừ phí sàn đến hạn vào ký quỹ.');
                $amount = self::lesser(bcsub($owed, $done, 2), CommissionService::position($shop->id)['payout']);
                if (bccomp($amount, '0', 2) > 0) {
                    $reference = 'CAN-TRU-'.$local->format('Ym');
                    $note = 'Cấn trừ phí sàn đến hạn vào tiền đơn ZaloPay sàn chưa chuyển.';
                    $fee = SellerLedgerEntry::create(['shop_id' => $shop->id, 'type' => SellerLedgerEntry::PAYMENT, 'amount' => $amount, 'reference' => $reference, 'note' => $note]);
                    SellerLedgerEntry::create(['shop_id' => $shop->id, 'type' => SellerLedgerEntry::PAYMENT, 'amount' => bcmul($amount, '-1', 2), 'reference' => $reference, 'note' => $note]);
                    $this->audit->record(null, 'seller_ledger_entries', $fee->id, 'ledger.fee_offset', null, null, $reference.' '.$amount);
                    $this->notify($shop, 'FEE_OFFSET', 'fee-offset|'.$fee->id, 'Sàn đã cấn trừ '.self::money($amount)." phí sàn đến hạn của gian hàng \"{$shop->name}\" vào tiền đơn ZaloPay chưa chuyển (mã {$reference}).");
                }
                if (bccomp($done, '0', 2) <= 0 && bccomp($amount, '0', 2) <= 0) {
                    return 0;
                }
                $this->releaseIfPaid($shop, null);

                return 1;
            }, 3);
        }

        return $offset;
    }

    /**
     * Áp các bậc quá hạn còn thiếu cho một gian hàng đang hoạt động.
     *
     * Applies, once each, the overdue steps the shop has reached. Each step that changes the shop has a reason, an
     * audit row and a notification (broadcast after commit).
     *
     * @return list<string> the steps applied in this run
     */
    public function escalate(int $shopId, ?CarbonInterface $now = null): array
    {
        return DB::transaction(function () use ($shopId, $now): array {
            $shop = Shop::whereKey($shopId)->lockForUpdate()->first();
            $owed = $shop ? self::overdue($shop->id, $now) : '0.00';
            $since = $shop ? self::overdueSince($shop->id) : null;
            $days = $shop ? self::overdueDays($shop->id, $now) : null;
            if (! $shop || $shop->status !== ShopStatus::ACTIVE || $days === null || bccomp($owed, '0', 2) <= 0) {
                return [];
            }
            $steps = self::steps();
            $money = self::money($owed);
            $applied = [];
            if ($days >= $steps[self::REMIND] && $this->notify($shop, 'FEE_OVERDUE', 'fee-overdue|'.$shop->id.'|'.$since->toDateString(),
                "Gian hàng \"{$shop->name}\" đang quá hạn thanh toán phí sàn (còn {$money}). Quá hạn {$steps[self::DEMOTE]} ngày gian hàng bị giảm hiển thị và mất huy hiệu uy tín, {$steps[self::ZALOPAY_ONLY]} ngày chỉ nhận đơn ZaloPay. Gian hàng không bị khóa.")) {
                $applied[] = self::REMIND;
            }
            if ($days >= $steps[self::DEMOTE] && $shop->fee_demoted_at === null) {
                $this->restrict($shop, 'fee_demoted_at', 'shop.fee_demoted', 'FEE_DEMOTED',
                    "Giảm hiển thị, gỡ huy hiệu uy tín: phí sàn quá hạn {$days} ngày (còn {$money}).",
                    "Gian hàng \"{$shop->name}\" bị giảm hiển thị và tạm mất huy hiệu uy tín vì phí sàn quá hạn {$days} ngày (còn {$money}). Thanh toán ở trang Thu nhập để hiển thị bình thường trở lại.");
                $applied[] = self::DEMOTE;
            }
            if ($days >= $steps[self::ZALOPAY_ONLY] && $shop->fee_cod_blocked_at === null) {
                $this->restrict($shop, 'fee_cod_blocked_at', 'shop.fee_cod_blocked', 'FEE_COD_BLOCKED',
                    "Chỉ nhận đơn ZaloPay: phí sàn quá hạn {$days} ngày (còn {$money}).",
                    "Gian hàng \"{$shop->name}\" tạm thời chỉ nhận đơn thanh toán ZaloPay vì phí sàn quá hạn {$days} ngày (còn {$money}). Thanh toán ở trang Thu nhập để nhận COD trở lại.");
                $applied[] = self::ZALOPAY_ONLY;
            }

            return $applied;
        }, 3);
    }

    /** Đặt một bậc hạn chế (gian hàng vẫn hoạt động), ghi lý do, nhật ký và thông báo. */
    private function restrict(Shop $shop, string $column, string $action, string $type, string $reason, string $message): void
    {
        $shop->forceFill([$column => now(), 'trusted_at' => null])->save();
        $this->audit->record(null, 'shops', $shop->id, $action, $shop->status->value, $shop->status->value, $reason);
        $this->notify($shop, $type, strtolower($type).'|'.$shop->id.'|'.$shop->{$column}->format('Y-m-d H:i:s.u'), $message);
    }

    /**
     * Gỡ các bậc quá hạn khi đã đóng đủ phí quá hạn.
     *
     * Called after a fee payment or an offset is recorded, inside its transaction, with the shop row locked.
     */
    public function releaseIfPaid(Shop $shop, ?User $actor): bool
    {
        if (($shop->fee_demoted_at === null && $shop->fee_cod_blocked_at === null) || bccomp(self::overdue($shop->id), '0', 2) > 0) {
            return false;
        }
        $shop->forceFill(['fee_demoted_at' => null, 'fee_cod_blocked_at' => null])->save();
        $this->audit->record($actor, 'shops', $shop->id, 'shop.fee_restrictions_lifted', $shop->status->value, $shop->status->value, 'Đã thanh toán đủ phí sàn đến hạn.');
        $this->notify($shop, 'FEE_UNLOCKED', 'fee-unlocked|'.$shop->id.'|'.now()->format('Y-m-d H:i:s.u'),
            "Sàn đã nhận đủ phí sàn đến hạn, gian hàng \"{$shop->name}\" được hiển thị bình thường và nhận đơn COD trở lại.");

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
            ->selectRaw("seller_ledger_entries.shop_id, SUM(CASE WHEN type = 'ORDER' AND fee_withheld = 0 AND seller_ledger_entries.created_at < ? THEN commission ELSE 0 END) - SUM(CASE WHEN type = 'PAYMENT' AND amount > 0 THEN amount ELSE 0 END) AS owed",
                [CarbonImmutable::instance($before)->utc()->format('Y-m-d H:i:s.u')])
            ->groupBy('seller_ledger_entries.shop_id')->havingRaw('owed > 0')->orderBy('seller_ledger_entries.shop_id')->limit($limit)
            ->pluck('owed', 'shop_id')->map(fn ($owed): string => bcadd((string) $owed, '0', 2))->all();
    }

    /**
     * Cập nhật huy hiệu "Gian hàng uy tín".
     *
     * A shop is trusted when it is active, owes nothing overdue, is not at an overdue step, existed during each of
     * the last N fee periods whose due day has passed, and in each of them had paid every fee settled up to that
     * period by its due day (a period without any fee counts as paid on time). Returns how many shops are trusted.
     */
    public function refreshTrust(?CarbonInterface $now = null): int
    {
        $periods = max(1, (int) config('marketplace.trusted_shop_periods'));
        $local = self::local($now);
        // The month whose fee fell due most recently (its due day has ended).
        $last = $local->startOfMonth()->subMonthsNoOverflow($local->day > self::dueDay() ? 1 : 2);
        $late = collect();
        for ($i = 0; $i < $periods; $i++) {
            $end = $last->subMonthsNoOverflow($i)->addMonthNoOverflow();
            $deadline = $end->setDay(self::dueDay())->addDay()->utc()->format('Y-m-d H:i:s.u');
            $late = $late->merge(SellerLedgerEntry::query()->select('shop_id')
                ->selectRaw('SUM(CASE WHEN '.self::OWED_FEE_SQL." AND created_at < ? THEN commission ELSE 0 END) - SUM(CASE WHEN type = 'PAYMENT' AND amount > 0 AND created_at < ? THEN amount ELSE 0 END) AS late",
                    [$end->utc()->format('Y-m-d H:i:s.u'), $deadline])
                ->groupBy('shop_id')->havingRaw('late > 0')->pluck('shop_id'));
        }
        $late = $late->merge(array_keys($this->activeOwing(self::overdueCutoff($now), PHP_INT_MAX)))->unique()->values();
        $openedBy = $last->subMonthsNoOverflow($periods - 1)->addMonthNoOverflow()->utc()->format('Y-m-d H:i:s.u');
        $trusted = Shop::where('status', ShopStatus::ACTIVE)->where('created_at', '<', $openedBy)->whereNull('fee_demoted_at')->whereNull('fee_cod_blocked_at')
            ->whereNotIn('id', $late->all())
            // "Gỡ huy hiệu uy tín": no badge while the sanction is in force.
            ->whereNotIn('id', ShopSanction::inForce()->where('type', ShopSanctionType::REMOVE_BADGE->value)->select('shop_id'))->pluck('id');
        Shop::withTrashed()->whereNotNull('trusted_at')->whereNotIn('id', $trusted->all())->update(['trusted_at' => null]);
        Shop::whereIn('id', $trusted->all())->whereNull('trusted_at')->update(['trusted_at' => now()]);

        return $trusted->count();
    }

    /** Số nhỏ hơn trong hai số tiền. */
    private static function lesser(string $a, string $b): string
    {
        return bccomp($a, $b, 2) <= 0 ? $a : $b;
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
