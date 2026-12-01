<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The seller pays the platform fee by bank transfer (the platform's QR code) and says so here; an administrator checks
// the bank account and confirms (a PAYMENT ledger row) or rejects it. At most one open claim per shop.
// shops.fee_locked_at: the shop was suspended automatically for an overdue fee, so paying it in full reopens the shop.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_payment_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->decimal('amount', 15, 2);
            $table->string('reference', 100);
            $table->string('note', 1000)->nullable();
            $table->string('receipt_path', 255)->nullable();
            $table->string('status', 16)->default('PENDING');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->string('review_reason', 1000)->nullable();
            $table->foreignId('ledger_entry_id')->nullable()->unique()->constrained('seller_ledger_entries')->restrictOnDelete()->restrictOnUpdate();
            $table->unsignedBigInteger('pending_shop_id')->nullable()->storedAs("CASE WHEN status = 'PENDING' THEN shop_id ELSE NULL END")->unique();
            $table->index(['status', 'created_at', 'id']);
            $table->index(['shop_id', 'created_at', 'id']);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        DB::statement("ALTER TABLE `fee_payment_claims` ADD CONSTRAINT `fee_payment_claims_status_check` CHECK (`status` IN ('PENDING', 'CONFIRMED', 'REJECTED'))");
        DB::statement('ALTER TABLE `fee_payment_claims` ADD CONSTRAINT `fee_payment_claims_amount_check` CHECK (amount > 0)');
        DB::statement("ALTER TABLE `fee_payment_claims` ADD CONSTRAINT `fee_payment_claims_ledger_check` CHECK ((`status` = 'CONFIRMED') = (ledger_entry_id IS NOT NULL))");

        Schema::table('shops', function (Blueprint $table): void {
            $table->dateTime('fee_locked_at', 6)->nullable()->after('moderation_reason');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table): void {
            $table->dropColumn('fee_locked_at');
        });
        Schema::dropIfExists('fee_payment_claims');
    }
};
