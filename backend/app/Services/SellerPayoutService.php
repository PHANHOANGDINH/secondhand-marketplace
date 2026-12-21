<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use App\Enums\ShopOrderStatus;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Tiền sàn giữ hộ và phải chuyển cho từng gian hàng. Bán hàng miễn phí: không thu phần trăm trên đơn.
 *
 * What the platform holds for a shop and still has to transfer (DECIMAL + BCMath).
 *  revenue = items − the shop's own voucher − refunded returns
 *  ZaloPay: the platform holds the money → it owes the shop the whole revenue. A return the seller refunded from their
 *           own account (refund_paid_by SELLER) is added back: the platform still holds that money. Older returns
 *           refunded by an administrator (refund_paid_by null) left the platform's hands and are not.
 *  COD: the shop holds the money → the platform owes it only the platform-voucher subsidy.
 * A shop order is settled once, after its return window, when no return is still open.
 * Rows settled before selling became free keep the commission they were charged; new rows always have 0.
 */
class SellerPayoutService
{
    private const OPEN_RETURNS = [ReturnStatus::REQUESTED, ReturnStatus::APPROVED, ReturnStatus::DISPUTED, ReturnStatus::RETURN_SHIPPING, ReturnStatus::RECEIVED];

    /**
     * What the platform owes a shop, summed over its ledger rows. A negative PAYMENT is money transferred to the shop,
     * a DEPOSIT the deposit given back. In rows of the former fee process: a withheld fee is already out of `amount`,
     * any other commission was paid from the deposit (positive PAYMENT rows), so it is added back here.
     */
    public const PAYOUT_SQL = "COALESCE(SUM(CASE WHEN type = 'ORDER' AND fee_withheld = 1 THEN amount WHEN type = 'ORDER' THEN amount + commission WHEN type = 'DEPOSIT' THEN amount WHEN amount < 0 THEN amount ELSE 0 END), 0)";

    public function __construct(private AuditService $audit, private ShopNotifier $notifier) {}

    /**
     * Tính doanh thu và số tiền sàn phải chuyển của một phần đơn.
     *
     * `$sellerRefunds` is the part of the refunds the seller paid themselves.
     */
    public static function figures(ShopOrder $part, PaymentMethod $method, string $refunds, string $sellerRefunds = '0.00'): array
    {
        $gross = bcsub((string) $part->subtotal, (string) $part->discount_shop, 2);
        $revenue = bccomp($refunds, $gross, 2) >= 0 ? '0.00' : bcsub($gross, $refunds, 2);
        $subsidy = bcadd((string) $part->discount_platform, '0', 2);

        return ['gross' => $gross, 'refunds' => $refunds, 'platform_subsidy' => $subsidy, 'commission_rate' => '0.0000', 'commission' => '0.00',
            'amount' => $method === PaymentMethod::ZALOPAY ? bcadd($revenue, $sellerRefunds, 2) : $subsidy];
    }

    /** Chốt sổ các đơn đã qua hạn trả hàng; trả về số đơn đã chốt. */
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
                    // Shop order, then shop: the order of ShopOrderService and ReturnService.
                    $locked = ShopOrder::whereKey($part->id)->lockForUpdate()->firstOrFail();
                    Shop::withTrashed()->whereKey($locked->shop_id)->lockForUpdate()->firstOrFail();
                    $refunds = bcadd((string) $locked->returnRequests()->where('status', ReturnStatus::REFUNDED)->sum('refund_amount'), '0', 2);
                    $bySeller = bcadd((string) $locked->returnRequests()->where('status', ReturnStatus::REFUNDED)->where('refund_paid_by', 'SELLER')->sum('refund_amount'), '0', 2);
                    SellerLedgerEntry::create(['shop_id' => $locked->shop_id, 'type' => SellerLedgerEntry::ORDER, 'shop_order_id' => $locked->id, 'payment_method' => $method->value,
                        'fee_withheld' => false, ...self::figures($locked, $method, $refunds, $bySeller)]);
                });
                $settled++;
            } catch (UniqueConstraintViolationException) {
                // Settled by a parallel run.
            }
        }

        return $settled;
    }

    /** Số tiền sàn còn phải chuyển cho gian hàng. */
    public static function payout(int $shopId): string
    {
        return bcadd((string) SellerLedgerEntry::where('shop_id', $shopId)->selectRaw(self::PAYOUT_SQL.' AS payout')->value('payout'), '0', 2);
    }

    /**
     * Ghi nhận một khoản sàn đã chuyển khoản cho gian hàng (chuyển tay, ngoài hệ thống).
     *
     * The amount may not exceed what the platform still owes.
     */
    public function recordPayment(User $admin, Shop $shop, array $data): SellerLedgerEntry
    {
        return DB::transaction(function () use ($admin, $shop, $data): SellerLedgerEntry {
            $locked = Shop::withTrashed()->whereKey($shop->id)->lockForUpdate()->firstOrFail();
            $owed = self::payout($locked->id);
            $amount = bcadd($data['amount'], '0', 2);
            abort_unless(bccomp($owed, '0', 2) > 0 && bccomp($amount, $owed, 2) <= 0, 409, 'The amount is more than is owed to this shop.');
            $entry = SellerLedgerEntry::create(['shop_id' => $locked->id, 'type' => SellerLedgerEntry::PAYMENT, 'amount' => bcmul($amount, '-1', 2), 'reference' => trim($data['reference']), 'note' => isset($data['note']) ? trim($data['note']) : null, 'created_by' => $admin->id]);
            $this->audit->record($admin, 'seller_ledger_entries', $entry->id, 'ledger.payment_to_shop', null, null, $entry->reference.' '.$amount);
            $this->notifier->owner($locked, 'LEDGER_PAYMENT', 'ledger-payment|'.$entry->id, 'Sàn đã chuyển '.Money::vnd($amount).' cho gian hàng "'.$locked->name.'" (mã '.$entry->reference.').', '/seller/finance');

            return $entry;
        });
    }
}
