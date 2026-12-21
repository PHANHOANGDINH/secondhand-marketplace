<?php

namespace App\Services;

use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopDepositEntry;
use Illuminate\Support\Facades\DB;

/**
 * Trả lại ký quỹ còn lại cho người bán khi sàn bỏ ký quỹ (chạy một lần, chạy lại không trả thêm).
 *
 * The remaining deposit of each shop becomes money the platform has to transfer: a REFUND (−) in shop_deposit_entries
 * and a DEPOSIT (+) in the seller ledger, in one transaction with the shop row locked. The balance is then 0, so a
 * repeated run finds nothing. An administrator transfers it as any other payout.
 */
class DepositReleaseService
{
    public function __construct(private AuditService $audit, private ShopNotifier $notifier) {}

    /**
     * Các gian hàng còn ký quỹ dương.
     *
     * @return array<int, string> shop id => balance
     */
    public static function remaining(): array
    {
        return ShopDepositEntry::query()->select('shop_id')->selectRaw('SUM(amount) AS balance')->groupBy('shop_id')->havingRaw('balance > 0')->orderBy('shop_id')
            ->pluck('balance', 'shop_id')->map(fn ($balance): string => bcadd((string) $balance, '0', 2))->all();
    }

    /** Trả ký quỹ của một gian hàng; trả về số tiền ('0.00' nếu không còn gì). */
    public function release(int $shopId): string
    {
        return DB::transaction(function () use ($shopId): string {
            $shop = Shop::withTrashed()->whereKey($shopId)->lockForUpdate()->firstOrFail();
            $balance = bcadd((string) ShopDepositEntry::where('shop_id', $shop->id)->sum('amount'), '0', 2);
            if (bccomp($balance, '0', 2) <= 0) {
                return '0.00';
            }
            $reference = 'TRA-KQ-'.$shop->id;
            $note = 'Sàn bỏ ký quỹ: trả lại toàn bộ số dư cho người bán.';
            $refund = ShopDepositEntry::create(['user_id' => $shop->owner_id, 'shop_id' => $shop->id, 'type' => ShopDepositEntry::REFUND, 'amount' => bcmul($balance, '-1', 2), 'reference' => $reference, 'note' => $note]);
            SellerLedgerEntry::create(['shop_id' => $shop->id, 'type' => SellerLedgerEntry::DEPOSIT, 'amount' => $balance, 'reference' => $reference, 'note' => $note]);
            $this->audit->record(null, 'shop_deposit_entries', $refund->id, 'deposit.released', $balance, '0.00', $note.' '.$reference.' '.$balance);
            $this->notifier->owner($shop, 'DEPOSIT_RELEASED', 'deposit-released|'.$refund->id, 'Sàn đã bỏ phí sàn và ký quỹ. '.Money::vnd($balance)." ký quỹ còn lại của gian hàng \"{$shop->name}\" được cộng vào tiền sàn sẽ chuyển cho bạn.", '/seller/finance');

            return $balance;
        }, 3);
    }
}
