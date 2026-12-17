<?php

namespace App\Services;

use App\Enums\ShopStatus;
use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopDepositEntry;
use App\Models\ShopDepositPayment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ký quỹ của gian hàng chính thức.
 *
 * The official shop's deposit (DECIMAL + BCMath, config/marketplace.php). The seller pays it through ZaloPay; the
 * balance is the sum of shop_deposit_entries, never stored. The fee owed is offset against it on the due day
 * (OFFSET −, with a fee PAYMENT + in the seller ledger: no money moves). Below the minimum the shop must top it up
 * within the grace days, or it sells only through ZaloPay (never locked). A closed shop's deposit is held, then the
 * fee still owed is offset and an administrator refunds the rest by hand (the sandbox has no refund API).
 * Lock order: account, shop, deposit payment.
 */
class ShopDepositService
{
    /** Tiền ký quỹ tối đa một lần nộp. */
    public const MAX_AMOUNT = '50000000.00';

    public function __construct(private ZaloPayGateway $gateway, private AuditService $audit) {}

    /** Mức ký quỹ tối thiểu. */
    public static function minimum(): string
    {
        $min = (string) config('marketplace.shop_deposit_min');
        abort_unless(preg_match('/^\d{1,13}(\.\d{1,2})?$/D', $min) === 1, 500, 'Invalid deposit minimum.');

        return bcadd($min, '0', 2);
    }

    /** Số dư ký quỹ hiện tại. */
    public static function balance(int $shopId): string
    {
        return bcadd((string) ShopDepositEntry::where('shop_id', $shopId)->sum('amount'), '0', 2);
    }

    /** Số còn thiếu so với mức tối thiểu (0 với người bán cá nhân). */
    public static function shortfall(Shop $shop): string
    {
        if ($shop->official_at === null) {
            return '0.00';
        }
        $missing = bcsub(self::minimum(), self::balance($shop->id), 2);

        return bccomp($missing, '0', 2) > 0 ? $missing : '0.00';
    }

    /**
     * Mở một lượt nộp ký quỹ qua ZaloPay.
     *
     * Only an official shop that is short of the minimum; at least the shortfall, a whole VND amount. A pending
     * attempt of the same amount still valid is returned again. The gateway is called after commit.
     */
    public function start(User $user, string $amount): ShopDepositPayment
    {
        $this->gateway->configured();
        $amount = bcadd($amount, '0', 2);
        $payment = DB::transaction(function () use ($user, $amount): ShopDepositPayment {
            $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $shop = Shop::where('owner_id', $owner->id)->lockForUpdate()->firstOrFail();
            $shortfall = self::shortfall($shop);
            abort_unless(bccomp($shortfall, '0', 2) > 0, 409, 'The deposit is already at the minimum.');
            abort_unless(in_array($shop->status, [ShopStatus::ACTIVE, ShopStatus::CLOSED], true), 409, 'This shop cannot take a deposit now.');
            abort_unless(bccomp($amount, $shortfall, 2) >= 0 && bccomp($amount, self::MAX_AMOUNT, 2) <= 0, 422, 'The deposit must cover the shortfall.');
            ZaloPayGateway::amount($amount);
            $pending = ShopDepositPayment::where('shop_id', $shop->id)->where('status', ShopDepositPayment::PENDING)->where('amount', $amount)
                ->whereNotNull('order_url')->where('expires_at', '>', now()->addMinute())->lockForUpdate()->latest('id')->first();
            if ($pending) {
                return $pending;
            }

            return ShopDepositPayment::create(['user_id' => $owner->id, 'shop_id' => $shop->id, 'amount' => $amount, 'status' => ShopDepositPayment::PENDING,
                'transaction_reference' => now('Asia/Ho_Chi_Minh')->format('ymd').'_KQ'.str_replace('-', '', (string) Str::uuid()),
                'gateway_app_id' => (int) config('zalopay.app_id'), 'gateway_app_time' => now()->getTimestampMs(), 'expires_at' => now()->addSeconds(config('zalopay.expire_seconds'))]);
        }, 3);
        // Claimed once (a parallel request gets the same attempt back); external HTTP never runs in a transaction.
        if (ShopDepositPayment::whereKey($payment->id)->whereNull('gateway_requested_at')->update(['gateway_requested_at' => now()]) === 0) {
            return $payment->refresh();
        }
        $result = $this->gateway->createDeposit($payment);
        if (($result['return_code'] ?? null) === 1 && ZaloPayGateway::safeUrl($result['order_url'] ?? null)) {
            $payment->forceFill(['order_url' => $result['order_url']])->save();
        } else {
            $payment->forceFill(['status' => ShopDepositPayment::FAILED])->save();
            abort(502, 'ZaloPay could not open the deposit payment. Try again.');
        }

        return $payment;
    }

    /** Kết quả ZaloPay gửi về cho một lượt nộp ký quỹ: 1 nhận, 2 đã ghi trước đó, -1 từ chối. */
    public function callback(array $data): int
    {
        $payment = ShopDepositPayment::where('transaction_reference', $data['app_trans_id'] ?? '')->first();
        if (! $payment || (string) ($data['app_id'] ?? '') !== (string) $payment->gateway_app_id || ($data['app_user'] ?? '') !== 'seller-'.$payment->user_id || (string) ($data['app_time'] ?? '') !== (string) $payment->gateway_app_time) {
            return -1;
        }

        return $this->confirm($payment, $data);
    }

    /** Chủ động hỏi ZaloPay (người bán quay lại trang Thu nhập). */
    public function sync(ShopDepositPayment $payment): ShopDepositPayment
    {
        if ($payment->status !== ShopDepositPayment::PENDING || $payment->gateway_requested_at === null) {
            return $payment;
        }
        $result = $this->gateway->query($payment);
        if (($result['return_code'] ?? null) === 1) {
            $this->confirm($payment, $result);
        } elseif (($result['return_code'] ?? null) === 2 && ($result['is_processing'] ?? true) === false && $payment->expires_at->copy()->addMinute()->isPast()) {
            ShopDepositPayment::whereKey($payment->id)->where('status', ShopDepositPayment::PENDING)->update(['status' => ShopDepositPayment::FAILED, 'order_url' => null]);
        }

        return $payment->refresh();
    }

    /**
     * Ghi nhận tiền ký quỹ đã về (một lần cho mỗi giao dịch).
     *
     * Money that arrives is always credited, even after the attempt expired: a deposit is only a balance.
     */
    private function confirm(ShopDepositPayment $payment, array $data): int
    {
        $amount = $data['amount'] ?? null;
        $transaction = $data['zp_trans_id'] ?? null;
        if ((! is_int($amount) && ! is_string($amount)) || ! preg_match('/^[0-9]+$/D', (string) $amount) || bccomp((string) $amount, (string) $payment->amount, 2) !== 0
            || (! is_string($transaction) && ! is_int($transaction)) || ! preg_match('/^[1-9][0-9]{0,99}$/D', (string) $transaction)
            || (isset($data['app_trans_id']) && $data['app_trans_id'] !== $payment->transaction_reference)) {
            return -1;
        }
        try {
            return DB::transaction(function () use ($payment, $transaction): int {
                $owner = User::withTrashed()->whereKey($payment->user_id)->lockForUpdate()->firstOrFail();
                $shop = Shop::withTrashed()->whereKey($payment->shop_id)->lockForUpdate()->firstOrFail();
                $locked = ShopDepositPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if ($locked->gateway_transaction_id !== null) {
                    return hash_equals($locked->gateway_transaction_id, (string) $transaction) ? 2 : -1;
                }
                $from = $locked->status;
                $locked->forceFill(['status' => ShopDepositPayment::PAID, 'paid_at' => now(), 'gateway_transaction_id' => (string) $transaction, 'order_url' => null])->save();
                $entry = ShopDepositEntry::create(['user_id' => $owner->id, 'shop_id' => $shop->id, 'type' => ShopDepositEntry::DEPOSIT, 'amount' => $locked->amount, 'reference' => $locked->transaction_reference, 'deposit_payment_id' => $locked->id, 'note' => 'Nộp ký quỹ qua ZaloPay.']);
                $this->audit->record($owner, 'shop_deposit_payments', $locked->id, 'deposit.paid', $from, ShopDepositPayment::PAID, $locked->transaction_reference.' '.$locked->amount);
                $this->notify($owner, 'DEPOSIT_PAID', 'deposit-paid|'.$entry->id, 'Sàn đã nhận '.PlatformFeeService::money((string) $locked->amount)." ký quỹ của gian hàng \"{$shop->name}\". Số dư ký quỹ: ".PlatformFeeService::money(self::balance($shop->id)).'.');
                $this->restoreIfCovered($shop, $owner);

                return 1;
            }, 3);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                return -1;
            }
            throw $exception;
        }
    }

    /** Đủ mức tối thiểu thì bỏ hạn nạp và mở lại COD (gọi khi đã khóa dòng gian hàng). */
    private function restoreIfCovered(Shop $shop, ?User $actor): void
    {
        if (bccomp(self::shortfall($shop), '0', 2) > 0) {
            return;
        }
        $blocked = $shop->deposit_cod_blocked_at !== null;
        $shop->forceFill(['deposit_due_at' => null, 'deposit_cod_blocked_at' => null])->save();
        if ($blocked) {
            $this->audit->record($actor, 'shops', $shop->id, 'shop.deposit_cod_restored', $shop->status->value, $shop->status->value, 'Ký quỹ đã đủ mức tối thiểu.');
            $this->notifyShop($shop, 'DEPOSIT_RESTORED', 'deposit-restored|'.$shop->id.'|'.now()->format('Y-m-d H:i:s.u'), "Ký quỹ của gian hàng \"{$shop->name}\" đã đủ, gian hàng nhận đơn COD trở lại.");
        }
    }

    /**
     * Cấn trừ phí đang nợ vào ký quỹ.
     *
     * Inside the caller's transaction, with the shop row locked. Writes OFFSET (−) and the matching fee PAYMENT (+);
     * returns the amount offset. An official, open shop left short gets the grace days to top up.
     */
    public function offset(Shop $shop, string $owed, string $reference, string $note): string
    {
        $balance = self::balance($shop->id);
        $amount = bccomp($owed, $balance, 2) <= 0 ? $owed : $balance;
        if (bccomp($amount, '0', 2) <= 0) {
            return '0.00';
        }
        $entry = ShopDepositEntry::create(['user_id' => $shop->owner_id, 'shop_id' => $shop->id, 'type' => ShopDepositEntry::OFFSET, 'amount' => bcmul($amount, '-1', 2), 'reference' => $reference, 'note' => $note]);
        SellerLedgerEntry::create(['shop_id' => $shop->id, 'type' => SellerLedgerEntry::PAYMENT, 'amount' => $amount, 'reference' => $reference, 'note' => $note]);
        $this->audit->record(null, 'shop_deposit_entries', $entry->id, 'deposit.offset', null, null, $reference.' '.$amount);
        $this->notifyShop($shop, 'DEPOSIT_OFFSET', 'deposit-offset|'.$entry->id, 'Sàn đã cấn trừ '.PlatformFeeService::money($amount)." phí sàn vào ký quỹ của gian hàng \"{$shop->name}\" (mã {$reference}).");
        $this->requireTopUp($shop);

        return $amount;
    }

    /** Ký quỹ dưới mức: đặt hạn nạp bù (một lần cho mỗi lần thiếu). */
    public function requireTopUp(Shop $shop): bool
    {
        $missing = self::shortfall($shop);
        if (bccomp($missing, '0', 2) <= 0 || $shop->status !== ShopStatus::ACTIVE || $shop->deposit_due_at !== null || $shop->deposit_cod_blocked_at !== null) {
            return false;
        }
        $days = max(0, (int) config('marketplace.shop_deposit_grace_days'));
        $shop->forceFill(['deposit_due_at' => now()->addDays($days)])->save();
        $this->audit->record(null, 'shops', $shop->id, 'shop.deposit_requested', $shop->status->value, $shop->status->value, 'Ký quỹ thiếu '.$missing);
        $deadline = $shop->deposit_due_at->copy()->setTimezone(SellerReportRange::TIMEZONE)->format('H:i d/m/Y');
        $this->notifyShop($shop, 'DEPOSIT_REQUIRED', 'deposit-required|'.$shop->id.'|'.$shop->deposit_due_at->format('Y-m-d H:i:s.u'),
            "Gian hàng \"{$shop->name}\" cần nộp thêm ".PlatformFeeService::money($missing)." ký quỹ qua ZaloPay trước {$deadline}. Quá hạn gian hàng chỉ nhận đơn thanh toán ZaloPay (không bị khóa).");
        app(AssistantNudgeService::class)->depositLow($shop, $missing, $shop->deposit_due_at);

        return true;
    }

    /**
     * Quá hạn nạp ký quỹ: chỉ cho bán qua ZaloPay.
     *
     * @return int how many shops were switched to ZaloPay only
     */
    public function blockOverdue(?CarbonInterface $now = null, int $limit = 500): int
    {
        $now ??= now();
        $blocked = 0;
        $ids = Shop::where('status', ShopStatus::ACTIVE)->whereNotNull('official_at')->whereNull('deposit_cod_blocked_at')
            ->where('deposit_due_at', '<=', $now->format('Y-m-d H:i:s.u'))->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            $blocked += DB::transaction(function () use ($id, $now): int {
                $shop = Shop::whereKey($id)->lockForUpdate()->first();
                if (! $shop || $shop->deposit_cod_blocked_at !== null || $shop->deposit_due_at === null || $shop->deposit_due_at->greaterThan($now)) {
                    return 0;
                }
                if (bccomp(self::shortfall($shop), '0', 2) <= 0) {
                    $shop->forceFill(['deposit_due_at' => null])->save();

                    return 0;
                }
                $shop->forceFill(['deposit_cod_blocked_at' => $now])->save();
                $reason = 'Chưa nộp đủ ký quỹ '.PlatformFeeService::money(self::minimum()).' đúng hạn: chỉ nhận đơn ZaloPay.';
                $this->audit->record(null, 'shops', $shop->id, 'shop.deposit_cod_blocked', $shop->status->value, $shop->status->value, $reason);
                $this->notifyShop($shop, 'DEPOSIT_COD_BLOCKED', 'deposit-cod-blocked|'.$shop->id.'|'.$shop->deposit_cod_blocked_at->format('Y-m-d H:i:s.u'),
                    "Gian hàng \"{$shop->name}\" chưa nộp đủ ký quỹ nên tạm thời chỉ nhận đơn thanh toán ZaloPay. Nộp ký quỹ ở trang Thu nhập để nhận COD trở lại.");

                return 1;
            }, 3);
        }

        return $blocked;
    }

    /**
     * Gian hàng đã đóng hết thời gian giữ ký quỹ: cấn trừ phí còn nợ, báo quản trị viên hoàn phần còn lại.
     *
     * Safe to repeat: the fee still owed is offset once (reference DONG-…); the refund waits for an administrator.
     *
     * @return int how many shops are waiting for a refund now
     */
    public function settleClosed(?CarbonInterface $now = null, int $limit = 500): int
    {
        $now ??= now();
        $ids = Shop::withTrashed()->where('status', ShopStatus::CLOSED)->where('deposit_refund_due_at', '<=', $now->format('Y-m-d H:i:s.u'))->orderBy('id')->limit($limit)->pluck('id');
        $waiting = 0;
        foreach ($ids as $id) {
            $waiting += DB::transaction(function () use ($id): int {
                $shop = Shop::withTrashed()->whereKey($id)->lockForUpdate()->first();
                if (! $shop || $shop->status !== ShopStatus::CLOSED || $shop->closed_at === null) {
                    return 0;
                }
                $reference = 'DONG-'.$shop->closed_at->format('YmdHisu');
                $owed = CommissionService::position($shop->id)['fee'];
                if (bccomp($owed, '0', 2) > 0 && ! ShopDepositEntry::where('shop_id', $shop->id)->where('type', ShopDepositEntry::OFFSET)->where('reference', $reference)->exists()) {
                    $this->offset($shop, $owed, $reference, 'Cấn trừ phí sàn còn nợ vào ký quỹ khi gian hàng đóng.');
                }
                $balance = self::balance($shop->id);
                if (bccomp($balance, '0', 2) <= 0) {
                    return 0;
                }
                app(AdminNotificationService::class)->depositRefund($shop, $balance);

                return 1;
            }, 3);
        }

        return $waiting;
    }

    /**
     * Quản trị viên ghi nhận đã hoàn ký quỹ (chuyển khoản thủ công).
     *
     * The whole remaining balance, after the hold and the closing offset. `amount` must equal the balance now
     * (409 otherwise: it changed); the reference and note are required.
     */
    public function refund(User $admin, Shop $shop, array $data): ShopDepositEntry
    {
        return DB::transaction(function () use ($admin, $shop, $data): ShopDepositEntry {
            $locked = Shop::withTrashed()->whereKey($shop->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === ShopStatus::CLOSED && $locked->deposit_refund_due_at !== null && $locked->deposit_refund_due_at->lessThanOrEqualTo(now()), 409, 'This deposit is not due for a refund.');
            $reference = 'DONG-'.$locked->closed_at->format('YmdHisu');
            abort_if(bccomp(CommissionService::position($locked->id)['fee'], '0', 2) > 0 && ! ShopDepositEntry::where('shop_id', $locked->id)->where('type', ShopDepositEntry::OFFSET)->where('reference', $reference)->exists(), 409, 'The fee still owed has not been offset yet.');
            $balance = self::balance($locked->id);
            $amount = bcadd((string) $data['amount'], '0', 2);
            abort_unless(bccomp($balance, '0', 2) > 0 && bccomp($amount, $balance, 2) === 0, 409, 'The deposit balance changed. Reload and try again.');
            $entry = ShopDepositEntry::create(['user_id' => $locked->owner_id, 'shop_id' => $locked->id, 'type' => ShopDepositEntry::REFUND, 'amount' => bcmul($amount, '-1', 2), 'reference' => trim($data['reference']), 'note' => trim($data['note']), 'created_by' => $admin->id]);
            $this->audit->record($admin, 'shop_deposit_entries', $entry->id, 'deposit.refunded', $balance, '0.00', trim($data['reference']).': '.mb_substr(trim($data['note']), 0, 900));
            $this->notifyShop($locked, 'DEPOSIT_REFUNDED', 'deposit-refunded|'.$entry->id, 'Sàn đã hoàn '.PlatformFeeService::money($amount)." ký quỹ của gian hàng \"{$locked->name}\" (mã {$entry->reference}).");

            return $entry;
        }, 3);
    }

    /**
     * Gian hàng đã đóng đang chờ hoàn ký quỹ.
     *
     * @return list<array{shop: Shop, balance: string, fee_owed: string}>
     */
    public static function refundsDue(): array
    {
        return Shop::withTrashed()->where('status', ShopStatus::CLOSED)->where('deposit_refund_due_at', '<=', now()->format('Y-m-d H:i:s.u'))
            ->whereIn('id', ShopDepositEntry::query()->select('shop_id')->groupBy('shop_id')->havingRaw('SUM(amount) > 0'))->orderBy('deposit_refund_due_at')->limit(200)->get()
            ->map(fn (Shop $shop): array => ['shop' => $shop, 'balance' => self::balance($shop->id), 'fee_owed' => CommissionService::position($shop->id)['fee']])->all();
    }

    /** Thông báo cho chủ gian hàng. */
    private function notifyShop(Shop $shop, string $type, string $key, string $message): void
    {
        $owner = User::find($shop->owner_id);
        if ($owner) {
            $this->notify($owner, $type, $key, $message);
        }
    }

    /** Một thông báo (không trùng), phát sau khi giao dịch lưu xong. */
    private function notify(User $user, string $type, string $key, string $message): void
    {
        $row = $user->notifications()->firstOrCreate(['dedup_key' => hash('sha256', $key)], ['id' => (string) Str::uuid(), 'type' => $type, 'data' => ['type' => $type, 'message' => $message, 'target_route' => '/seller/finance']]);
        if ($row->wasRecentlyCreated) {
            $payload = (new NotificationResource($row))->resolve();
            DB::afterCommit(fn () => event(new NotificationCreated($user->id, $payload)));
        }
    }
}
