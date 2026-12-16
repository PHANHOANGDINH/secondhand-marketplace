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
 * Hạn đóng phí sàn, cấn trừ, các bậc xử lý khi quá hạn và huy hiệu uy tín.
 *
 * When the platform fee must be paid, and what happens when it is not. Only fees still owed count (COD orders and
 * rows settled before ZaloPay fees were withheld). The fee of the orders settled in a month is due by the due day
 * (10) of the next month, Vietnam time; on the due day it is first offset against ZaloPay money the platform has
 * not paid out yet. Payments go to the oldest fees first. Counting from the day after the due day of the oldest
 * unpaid fee (config marketplace.fee_overdue_steps): reminded, new listings blocked, shop hidden, shop suspended
 * (fee_locked_at; it can still appeal). Once the overdue fee is paid in full every step is lifted by itself.
 * Reminders before the due day start on the remind day (7). Shops that paid the last N periods on time are trusted.
 */
class PlatformFeeService
{
    public const REMIND = 'remind';

    public const BLOCK_LISTING = 'block_listing';

    public const HIDE_SHOP = 'hide_shop';

    public const LOCK = 'lock';

    /** Phí còn nợ của một dòng sổ cái (đơn ZaloPay đã trừ phí thì không nợ). */
    private const OWED_FEE_SQL = "type = 'ORDER' AND fee_withheld = 0";

    public function __construct(private AuditService $audit) {}

    /**
     * Số ngày quá hạn của từng bậc xử lý.
     *
     * @return array{remind: int, block_listing: int, hide_shop: int, lock: int}
     */
    public static function steps(): array
    {
        $days = array_map('trim', explode(',', (string) config('marketplace.fee_overdue_steps')));
        $valid = count($days) === 4 && array_filter($days, fn (string $day): bool => preg_match('/^\d{1,3}$/D', $day) === 1) === $days;
        $days = array_map('intval', $days);
        abort_unless($valid && $days === array_values(array_unique($days)) && $days === array_values(collect($days)->sort()->all()), 500, 'Invalid overdue steps.');

        return array_combine([self::REMIND, self::BLOCK_LISTING, self::HIDE_SHOP, self::LOCK], $days);
    }

    /** Ngày đến hạn trong tháng. */
    public static function dueDay(): int
    {
        return max(1, min(28, (int) config('commission.due_day')));
    }

    /**
     * Chặn đăng tin mới khi gian hàng đang ở bậc chặn đăng tin vì nợ phí quá hạn.
     *
     * New listings (create, publish, reopen, auction) are refused while the shop is at the "block listings" step.
     */
    public static function assertCanList(?Shop $shop): void
    {
        if ($shop?->fee_listing_blocked_at !== null) {
            abort(response()->json(['message' => 'New listings are blocked until the overdue platform fee is paid.', 'code' => 'FEE_LISTING_BLOCKED'], 403));
        }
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
     * Tác vụ định kỳ: cấn trừ phí đến hạn, nhắc trước hạn, áp các bậc quá hạn, cập nhật huy hiệu uy tín.
     *
     * The scheduled run, safe to repeat: offsets due fees against unpaid ZaloPay money, reminds shops before the
     * due day (once a month), applies each overdue step once to active shops, then refreshes the trusted badge.
     *
     * @return array{offset: int, reminded: int, blocked: int, hidden: int, locked: int, trusted: int}
     */
    public function enforce(?CarbonInterface $now = null, int $limit = 500): array
    {
        $result = ['offset' => $this->offsetDue($now, $limit), 'reminded' => 0, 'blocked' => 0, 'hidden' => 0, 'locked' => 0, 'trusted' => 0];
        foreach (array_keys($this->activeOwing(self::overdueCutoff($now), $limit)) as $shopId) {
            foreach ($this->escalate($shopId, $now) as $step) {
                $key = [self::REMIND => 'reminded', self::BLOCK_LISTING => 'blocked', self::HIDE_SHOP => 'hidden', self::LOCK => 'locked'][$step];
                $result[$key]++;
            }
        }
        $local = self::local($now);
        if ($local->day >= (int) config('commission.remind_day') && $local->day <= self::dueDay()) {
            foreach ($this->activeOwing($local->startOfMonth(), $limit) as $shopId => $owed) {
                $shop = Shop::find($shopId);
                // Only the fee falling due now (an overdue one has its own steps), less what the ZaloPay money not
                // yet paid out will cover on the due day.
                $owed = $shop ? bcsub($owed, self::overdue($shop->id, $now), 2) : '0.00';
                $owed = bccomp($owed, '0', 2) > 0 ? bcsub($owed, self::lesser($owed, CommissionService::position($shop->id)['payout']), 2) : '0.00';
                if (bccomp($owed, '0', 2) <= 0) {
                    continue;
                }
                $deadline = $local->startOfMonth()->setDay(self::dueDay())->format('d/m/Y');
                if ($this->notify($shop, 'FEE_DUE', 'fee-due|'.$shop->id.'|'.$local->format('Y-m'),
                    "Gian hàng \"{$shop->name}\" còn ".self::money($owed)." phí sàn cần thanh toán trước hết ngày {$deadline}. Quá hạn gian hàng sẽ lần lượt bị chặn đăng tin mới, ẩn và tạm khóa.")) {
                    $result['reminded']++;
                    app(AssistantNudgeService::class)->feeDue($shop, $owed, $deadline, $local->format('Y-m'));
                }
            }
        }
        $result['trusted'] = $this->refreshTrust($now);

        return $result;
    }

    /**
     * Cấn trừ phí đến hạn vào tiền đơn ZaloPay sàn chưa chuyển.
     *
     * On and after the due day, the fee due (COD orders) is paid out of the ZaloPay money the platform still owes the
     * shop: two PAYMENT rows of the same amount, the fee paid (+) and the payout made (−), no money moved. Returns
     * how many shops were offset.
     */
    public function offsetDue(?CarbonInterface $now = null, int $limit = 500): int
    {
        $cutoff = self::dueCutoff($now);
        $shopIds = SellerLedgerEntry::query()->select('shop_id')
            ->selectRaw('SUM(CASE WHEN '.self::OWED_FEE_SQL." AND created_at < ? THEN commission ELSE 0 END) - SUM(CASE WHEN type = 'PAYMENT' AND amount > 0 THEN amount ELSE 0 END) AS owed, ".CommissionService::PAYOUT_SQL.' AS payout', [$cutoff->format('Y-m-d H:i:s.u')])
            ->groupBy('shop_id')->havingRaw('owed > 0 AND payout > 0')->orderBy('shop_id')->limit($limit)->pluck('shop_id');
        $offset = 0;
        foreach ($shopIds as $shopId) {
            $offset += DB::transaction(function () use ($shopId, $cutoff, $now): int {
                $shop = Shop::withTrashed()->whereKey($shopId)->lockForUpdate()->first();
                $amount = $shop ? self::lesser(self::owedBefore($shop->id, $cutoff), CommissionService::position($shop->id)['payout']) : '0.00';
                if (bccomp($amount, '0', 2) <= 0) {
                    return 0;
                }
                $reference = 'CAN-TRU-'.self::local($now)->format('Ym');
                $note = 'Cấn trừ phí sàn đến hạn vào tiền đơn ZaloPay sàn chưa chuyển.';
                $fee = SellerLedgerEntry::create(['shop_id' => $shop->id, 'type' => SellerLedgerEntry::PAYMENT, 'amount' => $amount, 'reference' => $reference, 'note' => $note]);
                SellerLedgerEntry::create(['shop_id' => $shop->id, 'type' => SellerLedgerEntry::PAYMENT, 'amount' => bcmul($amount, '-1', 2), 'reference' => $reference, 'note' => $note]);
                $this->audit->record(null, 'seller_ledger_entries', $fee->id, 'ledger.fee_offset', null, null, $reference.' '.$amount);
                $this->notify($shop, 'FEE_OFFSET', 'fee-offset|'.$fee->id, 'Sàn đã cấn trừ '.self::money($amount)." phí sàn đến hạn của gian hàng \"{$shop->name}\" vào tiền đơn ZaloPay chưa chuyển (mã {$reference}).");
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
                "Gian hàng \"{$shop->name}\" đang quá hạn thanh toán phí sàn (còn {$money}). Quá hạn {$steps[self::BLOCK_LISTING]} ngày sẽ bị chặn đăng tin mới, {$steps[self::HIDE_SHOP]} ngày bị ẩn khỏi trang công khai, {$steps[self::LOCK]} ngày bị tạm khóa.")) {
                $applied[] = self::REMIND;
            }
            if ($days >= $steps[self::BLOCK_LISTING] && $shop->fee_listing_blocked_at === null) {
                $this->restrict($shop, 'fee_listing_blocked_at', 'shop.fee_listing_blocked', 'FEE_LISTING_BLOCKED',
                    "Chặn đăng tin mới: phí sàn quá hạn {$days} ngày (còn {$money}).",
                    "Gian hàng \"{$shop->name}\" bị chặn đăng tin mới vì phí sàn quá hạn {$days} ngày (còn {$money}). Thanh toán ở trang Thu nhập để mở lại.");
                $applied[] = self::BLOCK_LISTING;
            }
            if ($days >= $steps[self::HIDE_SHOP] && $shop->fee_hidden_at === null) {
                $this->restrict($shop, 'fee_hidden_at', 'shop.fee_hidden', 'FEE_HIDDEN',
                    "Ẩn gian hàng khỏi trang công khai: phí sàn quá hạn {$days} ngày (còn {$money}).",
                    "Gian hàng \"{$shop->name}\" đã bị ẩn khỏi trang công khai vì phí sàn quá hạn {$days} ngày (còn {$money}). Thanh toán ở trang Thu nhập để hiển thị lại.");
                $applied[] = self::HIDE_SHOP;
            }
            if ($days >= $steps[self::LOCK]) {
                $this->lock($shop, $owed, $days);
                $applied[] = self::LOCK;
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
     * Gỡ các bậc xử lý khi đã đóng đủ phí quá hạn.
     *
     * Lifts every overdue step once the overdue fee is paid: new listings and the public shop come back, and a shop
     * suspended for the fee reopens (unless its owner's account is not active). Called after a fee payment or an
     * offset is recorded, inside its transaction, with the shop row locked.
     */
    public function releaseIfPaid(Shop $shop, ?User $actor): bool
    {
        $restricted = $shop->fee_listing_blocked_at !== null || $shop->fee_hidden_at !== null;
        $feeLocked = $shop->status === ShopStatus::SUSPENDED && $shop->fee_locked_at !== null;
        if ((! $restricted && ! $feeLocked) || bccomp(self::overdue($shop->id), '0', 2) > 0) {
            return false;
        }
        $owner = User::find($shop->owner_id);
        $reopen = $feeLocked && $owner && $owner->status === UserStatus::ACTIVE;
        $reason = 'Đã thanh toán đủ phí sàn đến hạn.';
        if ($restricted) {
            $shop->forceFill(['fee_listing_blocked_at' => null, 'fee_hidden_at' => null])->save();
            $this->audit->record($actor, 'shops', $shop->id, 'shop.fee_restrictions_lifted', $shop->status->value, $shop->status->value, $reason);
        }
        if ($reopen) {
            $shop->forceFill(['status' => ShopStatus::ACTIVE, 'moderation_reason' => $reason, 'fee_locked_at' => null])->save();
            $this->audit->record($actor, 'shops', $shop->id, 'shop.fee_unlocked', ShopStatus::SUSPENDED->value, ShopStatus::ACTIVE->value, $reason);
        }
        if ($reopen || ($restricted && $shop->status === ShopStatus::ACTIVE)) {
            $this->notify($shop, 'FEE_UNLOCKED', 'fee-unlocked|'.$shop->id.'|'.now()->format('Y-m-d H:i:s.u'), $reopen
                ? "Sàn đã nhận đủ phí sàn đến hạn, gian hàng \"{$shop->name}\" đã được mở lại."
                : "Sàn đã nhận đủ phí sàn đến hạn, gian hàng \"{$shop->name}\" được đăng tin và hiển thị lại.");
        }

        return $reopen || $restricted;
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

    /** Tạm khóa gian hàng (bậc cuối), trong giao dịch đã khóa dòng gian hàng. */
    private function lock(Shop $shop, string $owed, int $days): void
    {
        $reason = "Tạm khóa tự động: phí sàn quá hạn {$days} ngày (còn ".self::money($owed).').';
        $shop->forceFill(['status' => ShopStatus::SUSPENDED, 'moderation_reason' => $reason, 'fee_locked_at' => now(), 'trusted_at' => null])->save();
        $this->audit->record(null, 'shops', $shop->id, 'shop.fee_locked', ShopStatus::ACTIVE->value, ShopStatus::SUSPENDED->value, $reason);
        // Resolved lazily, like ShopService: AuctionService depends on the shop services.
        app(AuctionService::class)->cancelForSuspendedShop(null, $shop, 'Gian hàng bị tạm khóa vì chưa thanh toán phí sàn');
        $this->notify($shop, 'FEE_LOCKED', 'fee-locked|'.$shop->id.'|'.$shop->fee_locked_at->format('Y-m-d H:i:s.u'),
            "Gian hàng \"{$shop->name}\" đã bị tạm khóa vì phí sàn quá hạn {$days} ngày (còn ".self::money($owed).'). Thanh toán qua mã QR ở trang Thu nhập hoặc gửi kháng nghị; sàn xác nhận đủ phí thì gian hàng tự mở lại.');
    }

    /**
     * Cập nhật huy hiệu "Gian hàng uy tín".
     *
     * A shop is trusted when it is active, owes nothing overdue, existed during each of the last N fee periods whose
     * due day has passed, and in each of them had paid every fee settled up to that period by its due day (a period
     * without any fee counts as paid on time). Returns how many shops are trusted now.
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
        $trusted = Shop::where('status', ShopStatus::ACTIVE)->where('created_at', '<', $openedBy)->whereNull('fee_listing_blocked_at')->whereNull('fee_hidden_at')
            ->whereNotIn('id', $late->all())->pluck('id');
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
