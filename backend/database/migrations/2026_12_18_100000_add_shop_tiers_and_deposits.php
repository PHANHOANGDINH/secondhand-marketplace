<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Two seller tiers and the official shop's deposit (config/marketplace.php).
// shops.official_at: the month's completed revenue reached the threshold; the fee applies from then on.
// shops.deposit_due_at: the deposit (or a top-up) must reach the minimum by then; deposit_cod_blocked_at: it did
// not, so the shop sells only through ZaloPay until it does. fee_demoted_at / fee_cod_blocked_at: the overdue-fee
// steps (lower visibility, ZaloPay only); an unpaid fee never locks a shop. closed_at: the seller closed the shop
// (status CLOSED); its deposit is held until deposit_refund_due_at, then refunded less the fee still owed.
// shop_deposit_entries: the deposit ledger (signed amounts, never a stored balance): DEPOSIT paid through ZaloPay,
// OFFSET against the fee owed, REFUND paid back by an administrator. shop_deposit_payments: the ZaloPay attempts.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table): void {
            $table->dateTime('official_at', 6)->nullable()->after('trusted_at');
            $table->dateTime('deposit_due_at', 6)->nullable()->after('official_at');
            $table->dateTime('deposit_cod_blocked_at', 6)->nullable()->after('deposit_due_at');
            $table->dateTime('fee_demoted_at', 6)->nullable()->after('deposit_cod_blocked_at');
            $table->dateTime('fee_cod_blocked_at', 6)->nullable()->after('fee_demoted_at');
            $table->dateTime('closed_at', 6)->nullable()->after('fee_cod_blocked_at');
            $table->dateTime('deposit_refund_due_at', 6)->nullable()->after('closed_at');
        });
        DB::statement('ALTER TABLE `shops` DROP CHECK `shops_status_enum_check`');
        DB::statement("ALTER TABLE `shops` ADD CONSTRAINT `shops_status_enum_check` CHECK (`status` IN ('PENDING', 'ACTIVE', 'SUSPENDED', 'REJECTED', 'CLOSED'))");

        Schema::create('shop_deposit_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->decimal('amount', 15, 2);
            $table->string('status', 16)->default('PENDING');
            $table->string('transaction_reference', 64)->unique();
            $table->unsignedBigInteger('gateway_app_id');
            $table->unsignedBigInteger('gateway_app_time');
            $table->string('gateway_transaction_id', 100)->nullable()->unique();
            $table->text('order_url')->nullable();
            $table->dateTime('gateway_requested_at', 6)->nullable();
            $table->dateTime('paid_at', 6)->nullable();
            $table->dateTime('expires_at', 6);
            $table->index(['shop_id', 'created_at', 'id']);
            $table->index(['status', 'expires_at']);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        DB::statement("ALTER TABLE `shop_deposit_payments` ADD CONSTRAINT `shop_deposit_payments_check` CHECK (`status` IN ('PENDING', 'PAID', 'FAILED') AND amount > 0)");

        Schema::create('shop_deposit_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->string('type', 8);
            $table->decimal('amount', 15, 2);
            $table->string('reference', 100);
            $table->foreignId('deposit_payment_id')->nullable()->unique()->constrained('shop_deposit_payments')->restrictOnDelete()->restrictOnUpdate();
            $table->string('note', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            // One offset or refund per reference: a scheduled run repeated adds nothing.
            $table->unique(['shop_id', 'type', 'reference']);
            $table->index(['user_id', 'created_at', 'id']);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        DB::statement("ALTER TABLE `shop_deposit_entries` ADD CONSTRAINT `shop_deposit_entries_check` CHECK ((`type` = 'DEPOSIT' AND amount > 0 AND deposit_payment_id IS NOT NULL) OR (`type` IN ('OFFSET', 'REFUND') AND amount < 0 AND deposit_payment_id IS NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_deposit_entries');
        Schema::dropIfExists('shop_deposit_payments');
        DB::statement('ALTER TABLE `shops` DROP CHECK `shops_status_enum_check`');
        DB::statement("ALTER TABLE `shops` ADD CONSTRAINT `shops_status_enum_check` CHECK (`status` IN ('PENDING', 'ACTIVE', 'SUSPENDED', 'REJECTED'))");
        Schema::table('shops', function (Blueprint $table): void {
            $table->dropColumn(['official_at', 'deposit_due_at', 'deposit_cod_blocked_at', 'fee_demoted_at', 'fee_cod_blocked_at', 'closed_at', 'deposit_refund_due_at']);
        });
    }
};
