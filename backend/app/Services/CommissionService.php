<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use App\Enums\ShopOrderStatus;
use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Hoa hồng của sàn và công nợ với từng gian hàng.
 *
 * Platform commission and the balance with each shop (DECIMAL + BCMath).
 *  revenue    = items − the shop's own voucher − refunded returns
 *  commission = rate × revenue, whole VND rounded down
 *  ZaloPay: the platform holds the money → it owes the shop revenue − commission.
 *  COD: the shop holds the money → the platform owes it only the platform-voucher subsidy, minus the commission.
 * A shop order is settled once, after its return window, when no return is still open.
 * `amount` is the net change; position() keeps the two sides apart: the platform pays the shop its full ZaloPay
 * revenue and the subsidies (payout), and the shop pays the fee of every order by bank transfer (fee, due monthly:
 * PlatformFeeService).
 */
class CommissionService
{
    private const OPEN_RETURNS = [ReturnStatus::REQUESTED, ReturnStatus::APPROVED, ReturnStatus::DISPUTED, ReturnStatus::RETURN_SHIPPING, ReturnStatus::RECEIVED];

    public function __construct(private AuditService $audit, private PlatformFeeService $fees) {}

    /** Tỷ lệ hoa hồng lấy từ cấu hình. */
    public static function rate(): string
    {
        $rate = (string) config('commission.rate');
        abort_unless(preg_match('/^0(\.\d{1,4})?$/D', $rate) === 1 && bccomp($rate, '0.5', 4) <= 0, 500, 'Invalid commission rate.');

        return bcadd($rate, '0', 4);
    }

    /**
     * Tính doanh thu, hoa hồng và số tiền phải trả của một phần đơn.
     *
     * The settlement figures of one shop order part, given its refunded amount.
     */
    public static function figures(ShopOrder $part, PaymentMethod $method, string $refunds): array
    {
        $rate = self::rate();
        $gross = bcsub((string) $part->subtotal, (string) $part->discount_shop, 2);
        $revenue = bccomp($refunds, $gross, 2) >= 0 ? '0.00' : bcsub($gross, $refunds, 2);
        $commission = bcadd(bcmul($revenue, $rate, 0), '0', 2);
        $subsidy = bcadd((string) $part->discount_platform, '0', 2);
        $amount = $method === PaymentMethod::ZALOPAY ? bcsub($revenue, $commission, 2) : bcsub($subsidy, $commission, 2);

        return ['gross' => $gross, 'refunds' => $refunds, 'platform_subsidy' => $subsidy, 'commission_rate' => $rate, 'commission' => $commission, 'amount' => $amount];
    }

    /**
     * Chốt sổ các đơn đã qua hạn trả hàng.
     *
     * Settles shop orders whose return window has passed. Returns how many were settled.
     */
    public function settleDue(int $limit = 200): int
    {
        $cutoff = now()->subDays((int) config('returns.window_days'))->format('Y-m-d H:i:s.u');
        $parts = ShopOrder::where('status', ShopOrderStatus::COMPLETED)->where('completed_at', '<=', $cutoff)
            ->whereDoesntHave('returnRequests', fn ($q) => $q->whereIn('status', array_map(fn (ReturnStatus $s) => $s->value, self::OPEN_RETURNS)))
            ->whereNotExists(fn ($q) => $q->from('seller_ledger_entries as l')->whereColumn('l.shop_order_id', 'shop_orders.id'))
            ->with('order.payments')->orderBy('completed_at')->orderBy('id')->limit($limit)->get();
        $settled = 0;
        foreach ($parts as $part) {
            $method = $part->order->payment_method;
            // Online orders are settled only when the payment was really received.
            if ($method === PaymentMethod::ZALOPAY && ! $part->order->payments->contains('status', PaymentStatus::PAID)) {
                continue;
            }
            try {
                DB::transaction(function () use ($part, $method): void {
                    $locked = ShopOrder::whereKey($part->id)->lockForUpdate()->firstOrFail();
                    $refunds = (string) $locked->returnRequests()->where('status', ReturnStatus::REFUNDED)->sum('refund_amount');
                    SellerLedgerEntry::create(['shop_id' => $locked->shop_id, 'type' => SellerLedgerEntry::ORDER, 'shop_order_id' => $locked->id, 'payment_method' => $method->value, ...self::figures($locked, $method, bcadd($refunds, '0', 2))]);
                });
                $settled++;
            } catch (UniqueConstraintViolationException) {
                // Settled by a parallel run.
            }
        }

        return $settled;
    }

    /** Số dư ròng giữa sàn và gian hàng. */
    public static function balance(int $shopId): string
    {
        return bcadd((string) SellerLedgerEntry::where('shop_id', $shopId)->sum('amount'), '0', 2);
    }

    /**
     * Tách riêng: sàn nợ gian hàng bao nhiêu, gian hàng nợ phí sàn bao nhiêu.
     *
     * What each side owes. payout: ZaloPay revenue and platform-voucher subsidies minus transfers to the shop;
     * fee: the commission of every settled order minus the fee the shop has paid. balance = payout − fee.
     *
     * @return array{payout: string, fee: string, balance: string}
     */
    public static function position(int $shopId): array
    {
        $row = SellerLedgerEntry::where('shop_id', $shopId)->selectRaw(self::PAYOUT_SQL.' AS payout, '.self::FEE_SQL.' AS fee')->first();
        $payout = bcadd((string) $row->payout, '0', 2);
        $fee = bcadd((string) $row->fee, '0', 2);

        return ['payout' => $payout, 'fee' => $fee, 'balance' => bcsub($payout, $fee, 2)];
    }

    /** Per ledger row: PAYMENT rows with a negative amount paid the shop, positive ones paid the fee. */
    public const PAYOUT_SQL = "COALESCE(SUM(CASE WHEN type = 'ORDER' THEN amount + commission WHEN amount < 0 THEN amount ELSE 0 END), 0)";

    public const FEE_SQL = "COALESCE(SUM(CASE WHEN type = 'ORDER' THEN commission WHEN amount > 0 THEN -amount ELSE 0 END), 0)";

    /**
     * Ghi nhận một khoản chuyển khoản giữa sàn và gian hàng.
     *
     * Money moved outside the system (bank transfer). TO_SHOP: the platform paid the shop; FROM_SHOP: the shop paid
     * the platform fee. The amount may not exceed what is owed in that direction. A shop suspended for an overdue
     * fee reopens once that fee is paid.
     */
    public function recordPayment(User $admin, Shop $shop, array $data): SellerLedgerEntry
    {
        return DB::transaction(function () use ($admin, $shop, $data): SellerLedgerEntry {
            $locked = Shop::withTrashed()->whereKey($shop->id)->lockForUpdate()->firstOrFail();
            $position = self::position($locked->id);
            $amount = bcadd($data['amount'], '0', 2);
            $toShop = $data['direction'] === 'TO_SHOP';
            $owed = $toShop ? $position['payout'] : $position['fee'];
            abort_unless(bccomp($owed, '0', 2) > 0 && bccomp($amount, $owed, 2) <= 0, 409, 'The amount is more than is owed in that direction.');
            $entry = SellerLedgerEntry::create(['shop_id' => $locked->id, 'type' => SellerLedgerEntry::PAYMENT, 'amount' => $toShop ? bcmul($amount, '-1', 2) : $amount, 'reference' => trim($data['reference']), 'note' => isset($data['note']) ? trim($data['note']) : null, 'created_by' => $admin->id]);
            $this->audit->record($admin, 'seller_ledger_entries', $entry->id, 'ledger.payment_'.strtolower($data['direction']), null, null, $entry->reference.' '.$amount);
            $this->notify($locked, $toShop, $amount, $entry);
            if (! $toShop) {
                $this->fees->releaseIfPaid($locked, $admin);
            }

            return $entry;
        });
    }

    /** Báo cho chủ gian hàng về khoản tiền vừa ghi nhận. */
    private function notify(Shop $shop, bool $toShop, string $amount, SellerLedgerEntry $entry): void
    {
        $owner = User::find($shop->owner_id);
        if (! $owner) {
            return;
        }
        $money = number_format((float) $amount, 0, ',', '.').' ₫';
        $message = $toShop ? 'Sàn đã chuyển '.$money.' cho gian hàng "'.$shop->name.'" (mã '.$entry->reference.').' : 'Sàn đã ghi nhận '.$money.' gian hàng "'.$shop->name.'" thanh toán phí sàn (mã '.$entry->reference.').';
        $row = $owner->notifications()->firstOrCreate(['dedup_key' => hash('sha256', 'ledger-payment|'.$entry->id)], ['id' => (string) Str::uuid(), 'type' => 'LEDGER_PAYMENT', 'data' => ['type' => 'LEDGER_PAYMENT', 'message' => $message, 'target_route' => '/seller/finance']]);
        if ($row->wasRecentlyCreated) {
            $payload = (new NotificationResource($row))->resolve();
            DB::afterCommit(fn () => event(new NotificationCreated($owner->id, $payload)));
        }
    }
}
