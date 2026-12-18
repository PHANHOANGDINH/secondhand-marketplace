<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\ShopDepositEntry;
use App\Models\ShopDepositPayment;
use Illuminate\Support\Str;

/** Ký quỹ đã nộp sẵn qua ZaloPay (như ShopDepositService ghi), để phí của các đơn được trừ vào. */
trait FundsDeposits
{
    private function fund(Shop $shop, string $amount): void
    {
        $reference = 'KQ-TEST-'.Str::upper(Str::random(10));
        $payment = ShopDepositPayment::create(['user_id' => $shop->owner_id, 'shop_id' => $shop->id, 'amount' => $amount, 'status' => ShopDepositPayment::PAID,
            'transaction_reference' => $reference, 'gateway_app_id' => 2553, 'gateway_app_time' => now()->getTimestampMs(), 'gateway_requested_at' => now(),
            'gateway_transaction_id' => (string) random_int(100000000, 999999999), 'paid_at' => now(), 'expires_at' => now()->addMinutes(15)]);
        ShopDepositEntry::create(['user_id' => $shop->owner_id, 'shop_id' => $shop->id, 'type' => ShopDepositEntry::DEPOSIT, 'amount' => $amount,
            'reference' => $reference, 'deposit_payment_id' => $payment->id]);
    }
}
