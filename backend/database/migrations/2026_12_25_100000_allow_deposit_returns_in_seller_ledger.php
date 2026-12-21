<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Selling is free and there is no deposit any more: what is left of a shop's deposit goes back to the seller. A ledger
// row DEPOSIT (+) adds it to the money the platform still has to transfer to the shop, matched by a REFUND (−) in
// shop_deposit_entries (deposits:release). Only the CHECK constraint changes; no table or column is dropped.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `seller_ledger_entries` DROP CHECK `seller_ledger_type_check`');
        DB::statement("ALTER TABLE `seller_ledger_entries` ADD CONSTRAINT `seller_ledger_type_check` CHECK ((`type` = 'ORDER' AND shop_order_id IS NOT NULL) OR (`type` = 'PAYMENT' AND shop_order_id IS NULL AND reference IS NOT NULL) OR (`type` = 'DEPOSIT' AND shop_order_id IS NULL AND reference IS NOT NULL AND amount > 0))");
    }

    public function down(): void
    {
        // Undo the release on both sides: the money is a deposit again.
        DB::transaction(function (): void {
            DB::table('shop_deposit_entries')->where('type', 'REFUND')->where('reference', 'like', 'TRA-KQ-%')->delete();
            DB::table('seller_ledger_entries')->where('type', 'DEPOSIT')->delete();
        });
        DB::statement('ALTER TABLE `seller_ledger_entries` DROP CHECK `seller_ledger_type_check`');
        DB::statement("ALTER TABLE `seller_ledger_entries` ADD CONSTRAINT `seller_ledger_type_check` CHECK ((`type` = 'ORDER' AND shop_order_id IS NOT NULL) OR (`type` = 'PAYMENT' AND shop_order_id IS NULL AND reference IS NOT NULL))");
    }
};
