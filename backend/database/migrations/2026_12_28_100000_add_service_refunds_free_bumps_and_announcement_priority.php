<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hoàn tiền dịch vụ, lượt đẩy tin miễn phí của Cửa hàng Pro, mức ưu tiên của dòng thông báo.
 *
 * Additive only. service_refunds: one refund per purchase (unique), sent to ZaloPay when the payment went through it,
 * otherwise recorded by an administrator as done by hand. pro_free_bumps: one row per free bump, counted by Vietnam
 * month. Pro packages get 5 free bumps a month, which administrators change per package.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_packages', function (Blueprint $table): void {
            $table->unsignedSmallInteger('free_bumps_per_month')->nullable()->after('bump_count');
        });
        DB::statement("ALTER TABLE `service_packages` ADD CONSTRAINT `service_packages_free_bumps_check` CHECK (free_bumps_per_month IS NULL OR (`type` = 'PRO_SHOP' AND free_bumps_per_month <= 100))");
        DB::table('service_packages')->where('type', 'PRO_SHOP')->update(['free_bumps_per_month' => 5]);

        Schema::create('service_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_purchase_id')->unique()->constrained('service_purchases')->restrictOnDelete()->restrictOnUpdate();
            $table->decimal('amount', 15, 2);
            $table->string('reason', 500);
            $table->enum('method', ['ZALOPAY', 'MANUAL']);
            $table->enum('status', ['PENDING', 'DONE', 'FAILED'])->default('PENDING');
            // m_refund_id sent to ZaloPay: the same one again after an unknown outcome, so it is never refunded twice.
            $table->string('refund_reference', 64)->nullable()->unique();
            $table->string('gateway_refund_id', 100)->nullable();
            $table->string('gateway_message', 255)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->foreignId('requested_by')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('refunded_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['status', 'method', 'updated_at']);
        });
        DB::statement("ALTER TABLE `service_refunds` ADD CONSTRAINT `service_refunds_check` CHECK (amount > 0 AND ((`status` = 'DONE') = (refunded_at IS NOT NULL)))");

        Schema::create('pro_free_bumps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('listing_boost_id')->constrained('listing_boosts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete()->restrictOnUpdate();
            $table->char('month', 7);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['shop_id', 'month']);
        });

        Schema::table('site_announcements', function (Blueprint $table): void {
            $table->unsignedTinyInteger('priority')->default(0)->after('link');
        });
    }

    public function down(): void
    {
        Schema::table('site_announcements', function (Blueprint $table): void {
            $table->dropColumn('priority');
        });
        Schema::dropIfExists('pro_free_bumps');
        Schema::dropIfExists('service_refunds');
        DB::statement('ALTER TABLE `service_packages` DROP CHECK `service_packages_free_bumps_check`');
        Schema::table('service_packages', function (Blueprint $table): void {
            $table->dropColumn('free_bumps_per_month');
        });
    }
};
