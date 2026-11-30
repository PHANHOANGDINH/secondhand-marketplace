<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Buyer voucher wallet and missions: "complete an order of X at this shop, get a voucher for your next one".
// Mission rewards are PRIVATE vouchers usable only by the buyer who earned them; existing vouchers stay PUBLIC.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_missions', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 16);
            $table->foreignId('shop_id')->nullable()->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->string('title', 120);
            $table->decimal('min_order_amount', 15, 2)->default(0);
            $table->string('reward_type', 16);
            $table->decimal('reward_value', 15, 2);
            $table->decimal('reward_max_discount', 15, 2)->nullable();
            $table->decimal('reward_min_order', 15, 2)->default(0);
            $table->unsignedSmallInteger('valid_days');
            $table->unsignedInteger('max_awards')->nullable();
            $table->unsignedInteger('awarded_count')->default(0);
            $table->string('status', 16)->default('ACTIVE');
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->index(['status', 'starts_at', 'ends_at', 'id']);
            $table->index(['shop_id', 'status', 'id']);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        DB::statement("ALTER TABLE `voucher_missions` ADD CONSTRAINT `voucher_missions_scope_check` CHECK ((`scope` = 'SHOP' AND shop_id IS NOT NULL) OR (`scope` = 'PLATFORM' AND shop_id IS NULL))");
        DB::statement("ALTER TABLE `voucher_missions` ADD CONSTRAINT `voucher_missions_status_check` CHECK (`status` IN ('ACTIVE', 'INACTIVE'))");
        DB::statement("ALTER TABLE `voucher_missions` ADD CONSTRAINT `voucher_missions_reward_check` CHECK (`reward_type` IN ('PERCENT', 'FIXED') AND reward_value > 0 AND min_order_amount >= 0 AND reward_min_order >= 0 AND (`reward_type` <> 'PERCENT' OR reward_value <= 100) AND (reward_max_discount IS NULL OR (`reward_type` = 'PERCENT' AND reward_max_discount > 0)))");
        DB::statement('ALTER TABLE `voucher_missions` ADD CONSTRAINT `voucher_missions_limits_check` CHECK (valid_days BETWEEN 1 AND 365 AND ends_at > starts_at AND (max_awards IS NULL OR max_awards >= 1))');

        Schema::table('vouchers', function (Blueprint $table): void {
            $table->string('visibility', 8)->default('PUBLIC')->after('status');
            $table->foreignId('mission_id')->nullable()->after('visibility')->constrained('voucher_missions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE `vouchers` ADD CONSTRAINT `vouchers_visibility_check` CHECK (`visibility` IN ('PUBLIC', 'PRIVATE'))");

        Schema::create('user_vouchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('voucher_id')->constrained('vouchers')->restrictOnDelete()->restrictOnUpdate();
            $table->string('source', 8);
            $table->foreignId('mission_id')->nullable()->constrained('voucher_missions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('shop_order_id')->nullable()->constrained('shop_orders')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['user_id', 'voucher_id']);
            // One reward per mission and completed order part, however often the job runs.
            $table->unique(['mission_id', 'shop_order_id']);
            $table->index(['user_id', 'created_at', 'id']);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        DB::statement("ALTER TABLE `user_vouchers` ADD CONSTRAINT `user_vouchers_source_check` CHECK (`source` IN ('SAVED', 'MISSION'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('user_vouchers');
        DB::statement('ALTER TABLE `vouchers` DROP CHECK `vouchers_visibility_check`');
        Schema::table('vouchers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('mission_id');
            $table->dropColumn('visibility');
        });
        Schema::dropIfExists('voucher_missions');
    }
};
