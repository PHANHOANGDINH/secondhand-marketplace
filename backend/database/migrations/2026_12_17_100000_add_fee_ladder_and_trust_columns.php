<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// seller_ledger_entries.fee_withheld: the fee of this ORDER row was taken out of the ZaloPay money the platform
// holds, so it is not owed separately (rows settled before this column keep the old meaning: fee owed).
// shops.fee_listing_blocked_at / fee_hidden_at: steps of an overdue platform fee before the shop is suspended
// (fee_locked_at). shops.trusted_at: the shop paid every recent fee period on time ("Gian hàng uy tín").
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_ledger_entries', function (Blueprint $table): void {
            $table->boolean('fee_withheld')->default(false)->after('commission');
        });
        Schema::table('shops', function (Blueprint $table): void {
            $table->dateTime('fee_listing_blocked_at', 6)->nullable()->after('fee_locked_at');
            $table->dateTime('fee_hidden_at', 6)->nullable()->after('fee_listing_blocked_at');
            $table->dateTime('trusted_at', 6)->nullable()->after('fee_hidden_at');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table): void {
            $table->dropColumn(['fee_listing_blocked_at', 'fee_hidden_at', 'trusted_at']);
        });
        Schema::table('seller_ledger_entries', function (Blueprint $table): void {
            $table->dropColumn('fee_withheld');
        });
    }
};
