<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Platform commission and the running balance between the platform and each shop.
// `amount` is signed: positive = the platform owes the shop, negative = the shop owes the platform.
// ORDER rows settle one completed shop order (once, after its return window); PAYMENT rows record money moved.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->string('type', 8);
            $table->foreignId('shop_order_id')->nullable()->unique()->constrained('shop_orders')->restrictOnDelete()->restrictOnUpdate();
            $table->string('payment_method', 16)->nullable();
            $table->decimal('gross', 15, 2)->default(0);
            $table->decimal('refunds', 15, 2)->default(0);
            $table->decimal('platform_subsidy', 15, 2)->default(0);
            $table->decimal('commission_rate', 5, 4)->default(0);
            $table->decimal('commission', 15, 2)->default(0);
            $table->decimal('amount', 15, 2);
            $table->string('reference', 100)->nullable();
            $table->string('note', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->index(['shop_id', 'created_at', 'id']);
            $table->index(['type', 'created_at', 'id']);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        DB::statement("ALTER TABLE `seller_ledger_entries` ADD CONSTRAINT `seller_ledger_type_check` CHECK ((`type` = 'ORDER' AND shop_order_id IS NOT NULL) OR (`type` = 'PAYMENT' AND shop_order_id IS NULL AND reference IS NOT NULL))");
        DB::statement('ALTER TABLE `seller_ledger_entries` ADD CONSTRAINT `seller_ledger_amounts_check` CHECK (gross >= 0 AND refunds >= 0 AND platform_subsidy >= 0 AND commission >= 0 AND commission_rate BETWEEN 0 AND 0.5)');
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_ledger_entries');
    }
};
