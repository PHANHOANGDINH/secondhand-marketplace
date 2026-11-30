<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Returns after delivery: one request per order line. Amounts are fixed by the server
// (paid share of the line, fee, refund = paid - fee); refunds are recorded with a reference.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_item_id')->unique()->constrained('order_items')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('shop_order_id')->constrained('shop_orders')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->string('status', 16)->default('REQUESTED');
            $table->string('reason', 24);
            $table->string('description', 1000);
            $table->json('evidence');
            $table->unsignedSmallInteger('quantity');
            $table->decimal('item_amount', 15, 2);
            $table->string('fee_payer', 8);
            $table->decimal('fee_amount', 15, 2);
            $table->decimal('refund_amount', 15, 2);
            $table->string('refund_account', 255)->nullable();
            $table->dateTime('respond_by', 6);
            $table->string('seller_note', 1000)->nullable();
            $table->string('dispute_reason', 1000)->nullable();
            $table->string('admin_note', 1000)->nullable();
            $table->dateTime('admin_decided_at', 6)->nullable();
            $table->string('return_carrier', 100)->nullable();
            $table->string('return_tracking_code', 100)->nullable();
            $table->string('refund_reference', 100)->nullable();
            $table->dateTime('responded_at', 6)->nullable();
            $table->dateTime('disputed_at', 6)->nullable();
            $table->dateTime('shipped_back_at', 6)->nullable();
            $table->dateTime('received_at', 6)->nullable();
            $table->dateTime('refunded_at', 6)->nullable();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->index(['shop_id', 'status', 'created_at', 'id']);
            $table->index(['buyer_id', 'created_at', 'id']);
            $table->index(['status', 'created_at', 'id']);
            $table->index('shop_order_id');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        DB::statement("ALTER TABLE `return_requests` ADD CONSTRAINT `return_requests_status_enum_check` CHECK (`status` IN ('REQUESTED', 'APPROVED', 'REJECTED', 'DISPUTED', 'RETURN_SHIPPING', 'RECEIVED', 'REFUNDED', 'CANCELLED'))");
        DB::statement("ALTER TABLE `return_requests` ADD CONSTRAINT `return_requests_reason_enum_check` CHECK (`reason` IN ('NOT_AS_DESCRIBED', 'DAMAGED', 'WRONG_ITEM', 'MISSING_PARTS', 'CHANGED_MIND', 'OTHER'))");
        DB::statement("ALTER TABLE `return_requests` ADD CONSTRAINT `return_requests_fee_payer_check` CHECK (`fee_payer` IN ('BUYER', 'SELLER'))");
        DB::statement('ALTER TABLE `return_requests` ADD CONSTRAINT `return_requests_quantity_check` CHECK (quantity BETWEEN 1 AND 99)');
        DB::statement('ALTER TABLE `return_requests` ADD CONSTRAINT `return_requests_amounts_check` CHECK (item_amount >= 0 AND fee_amount >= 0 AND fee_amount <= item_amount AND refund_amount = item_amount - fee_amount)');
    }

    public function down(): void
    {
        Schema::dropIfExists('return_requests');
    }
};
