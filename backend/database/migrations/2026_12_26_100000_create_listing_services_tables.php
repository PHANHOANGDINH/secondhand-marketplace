<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Paid listing services: posting and selling are free, sellers may buy visibility.
// service_packages: what is on sale (price, days, bumps, benefits), edited by administrators only.
// service_payments: one ZaloPay attempt; service_purchases: what was bought, with the package as it was then (snapshot).
// listing_boosts: the running service. One purchase gives one boost. BUMP counts down remaining_bumps, the others run
// until ends_at; paused_at: the shop is sanctioned, the time left is kept. PRO_SHOP belongs to the shop, not a listing.
// products.bumped_at: the last bump, for the order of lists. product_daily_stats: views and clicks a day (Vietnam date).
return new class extends Migration
{
    private const NUDGES = ['product_dwell', 'search_empty', 'price_hint', 'outbid', 'price_drop', 'low_stock', 'cart_abandoned', 'fee_due', 'fee_threshold', 'new_in_category',
        'greet_new', 'greet_return', 'greet_offers', 'greet_auctions', 'auction_upcoming', 'auction_ending', 'auction_reminder', 'auction_opened', 'cart_combine', 'deposit_low', 'auction_spotlight'];

    public function up(): void
    {
        Schema::create('service_packages', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->enum('type', ['BUMP', 'PRIORITY', 'HIGHLIGHT', 'PRO_SHOP']);
            $table->decimal('price', 15, 2);
            $table->unsignedSmallInteger('duration_days')->nullable();
            $table->unsignedSmallInteger('bump_count')->nullable();
            $table->text('benefits')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
            $table->dateTime('deleted_at', 6)->nullable();
            $table->index(['is_active', 'sort_order', 'id']);
        });
        DB::statement("ALTER TABLE `service_packages` ADD CONSTRAINT `service_packages_check` CHECK (price > 0 AND ((`type` = 'BUMP' AND bump_count >= 1 AND (bump_count = 1 OR duration_days >= 1)) OR (`type` <> 'BUMP' AND bump_count IS NULL AND duration_days >= 1)))");

        Schema::create('service_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->decimal('amount', 15, 2);
            $table->enum('status', ['PENDING', 'PAID', 'FAILED'])->default('PENDING');
            $table->string('transaction_reference', 64)->unique();
            $table->unsignedBigInteger('gateway_app_id');
            $table->unsignedBigInteger('gateway_app_time');
            $table->string('gateway_transaction_id', 100)->nullable()->unique();
            $table->text('order_url')->nullable();
            $table->dateTime('gateway_requested_at', 6)->nullable();
            $table->dateTime('paid_at', 6)->nullable();
            $table->dateTime('expires_at', 6);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['status', 'expires_at']);
        });
        DB::statement('ALTER TABLE `service_payments` ADD CONSTRAINT `service_payments_check` CHECK (amount > 0)');

        Schema::create('service_purchases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('service_package_id')->constrained('service_packages')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete()->restrictOnUpdate();
            $table->decimal('amount', 15, 2);
            $table->foreignId('payment_id')->unique()->constrained('service_payments')->restrictOnDelete()->restrictOnUpdate();
            $table->enum('status', ['PENDING', 'PAID', 'FAILED', 'REFUNDED'])->default('PENDING');
            $table->json('snapshot');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['shop_id', 'created_at', 'id']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('listing_boosts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('service_package_id')->constrained('service_packages')->restrictOnDelete()->restrictOnUpdate();
            // One purchase gives one boost: a repeated callback cannot add another.
            $table->foreignId('service_purchase_id')->unique()->constrained('service_purchases')->restrictOnDelete()->restrictOnUpdate();
            $table->enum('type', ['BUMP', 'PRIORITY', 'HIGHLIGHT', 'PRO_SHOP']);
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6)->nullable();
            $table->unsignedSmallInteger('remaining_bumps')->nullable();
            $table->unsignedInteger('bump_every_minutes')->nullable();
            $table->dateTime('next_bump_at', 6)->nullable();
            $table->enum('status', ['ACTIVE', 'PAUSED', 'EXPIRED'])->default('ACTIVE');
            $table->dateTime('paused_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['product_id', 'type', 'status', 'ends_at']);
            $table->index(['shop_id', 'type', 'status', 'ends_at']);
            $table->index(['type', 'status', 'ends_at']);
            $table->index(['status', 'next_bump_at']);
        });
        DB::statement("ALTER TABLE `listing_boosts` ADD CONSTRAINT `listing_boosts_check` CHECK ((`type` = 'PRO_SHOP') = (product_id IS NULL) AND (`type` = 'BUMP' OR ends_at IS NOT NULL) AND (`type` <> 'BUMP' OR remaining_bumps IS NOT NULL) AND ((`status` = 'PAUSED') = (paused_at IS NOT NULL)))");

        Schema::table('products', function (Blueprint $table): void {
            $table->dateTime('bumped_at', 6)->nullable()->after('published_at');
            $table->index(['status', 'bumped_at']);
        });
        Schema::table('shops', function (Blueprint $table): void {
            $table->string('cover_path')->nullable()->after('logo_path');
            $table->text('introduction')->nullable()->after('description');
        });

        Schema::create('product_daily_stats', function (Blueprint $table): void {
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->primary(['product_id', 'day']);
            $table->index('day');
        });

        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->enum('type', [...self::NUDGES, 'service_bump'])->change();
        });
    }

    public function down(): void
    {
        // Rows the former schema cannot hold.
        DB::table('assistant_nudges')->where('type', 'service_bump')->delete();
        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->enum('type', self::NUDGES)->change();
        });
        Schema::dropIfExists('product_daily_stats');
        Schema::table('shops', function (Blueprint $table): void {
            $table->dropColumn(['cover_path', 'introduction']);
        });
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex(['status', 'bumped_at']);
            $table->dropColumn('bumped_at');
        });
        Schema::dropIfExists('listing_boosts');
        Schema::dropIfExists('service_purchases');
        Schema::dropIfExists('service_payments');
        Schema::dropIfExists('service_packages');
    }
};
