<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The fee is now taken from the deposit order by order. When the deposit falls below the low mark the platform tops it
// up from the ZaloPay money it still holds for the shop: a TRANSFER row (+, no ZaloPay payment of its own), matched by
// a payout PAYMENT (−) in the seller ledger. Only the CHECK constraint changes.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `shop_deposit_entries` DROP CHECK `shop_deposit_entries_check`');
        DB::statement("ALTER TABLE `shop_deposit_entries` ADD CONSTRAINT `shop_deposit_entries_check` CHECK ((`type` = 'DEPOSIT' AND amount > 0 AND deposit_payment_id IS NOT NULL) OR (`type` = 'TRANSFER' AND amount > 0 AND deposit_payment_id IS NULL) OR (`type` IN ('OFFSET', 'REFUND') AND amount < 0 AND deposit_payment_id IS NULL))");
    }

    public function down(): void
    {
        // Rows the former constraint cannot hold.
        DB::table('shop_deposit_entries')->where('type', 'TRANSFER')->delete();
        DB::statement('ALTER TABLE `shop_deposit_entries` DROP CHECK `shop_deposit_entries_check`');
        DB::statement("ALTER TABLE `shop_deposit_entries` ADD CONSTRAINT `shop_deposit_entries_check` CHECK ((`type` = 'DEPOSIT' AND amount > 0 AND deposit_payment_id IS NOT NULL) OR (`type` IN ('OFFSET', 'REFUND') AND amount < 0 AND deposit_payment_id IS NULL))");
    }
};
