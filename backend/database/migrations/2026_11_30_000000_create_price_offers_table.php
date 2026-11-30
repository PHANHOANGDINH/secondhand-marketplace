<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Price negotiation: a buyer offers a price, the seller accepts, declines or counters.
// Once the seller answers, the units are held for that buyer until `expires_at`; an accepted
// price is used by the normal checkout. One open negotiation per buyer and product.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->string('status', 16)->default('PENDING');
            $table->unsignedSmallInteger('quantity');
            $table->decimal('list_price', 15, 2);
            $table->decimal('buyer_price', 15, 2);
            $table->decimal('seller_price', 15, 2)->nullable();
            $table->decimal('agreed_price', 15, 2)->nullable();
            $table->string('message', 500)->nullable();
            $table->string('seller_note', 500)->nullable();
            $table->boolean('held')->default(false);
            $table->dateTime('expires_at', 6);
            $table->unsignedInteger('rounds')->default(1);
            $table->foreignId('order_id')->nullable()->constrained('orders')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('closed_at', 6)->nullable();
            $table->unsignedBigInteger('open_buyer_id')->nullable()->storedAs("CASE WHEN status IN ('PENDING', 'COUNTERED', 'ACCEPTED') THEN buyer_id ELSE NULL END");
            $table->unique(['product_id', 'open_buyer_id']);
            $table->index(['shop_id', 'status', 'id']);
            $table->index(['buyer_id', 'id']);
            $table->index(['status', 'expires_at']);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        DB::statement("ALTER TABLE `price_offers` ADD CONSTRAINT `price_offers_status_enum_check` CHECK (`status` IN ('PENDING', 'COUNTERED', 'ACCEPTED', 'DECLINED', 'CANCELLED', 'EXPIRED', 'ORDERED'))");
        DB::statement('ALTER TABLE `price_offers` ADD CONSTRAINT `price_offers_quantity_check` CHECK (quantity BETWEEN 1 AND 99)');
        DB::statement('ALTER TABLE `price_offers` ADD CONSTRAINT `price_offers_prices_check` CHECK (list_price > 0 AND buyer_price > 0 AND (seller_price IS NULL OR seller_price > 0) AND (agreed_price IS NULL OR agreed_price > 0))');
        DB::statement("ALTER TABLE `price_offers` ADD CONSTRAINT `price_offers_agreed_check` CHECK (status NOT IN ('ACCEPTED', 'ORDERED') OR agreed_price IS NOT NULL)");
        DB::statement("ALTER TABLE `price_offers` ADD CONSTRAINT `price_offers_order_check` CHECK ((status = 'ORDERED') = (order_id IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('price_offers');
    }
};
