<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cờ dữ liệu mẫu cho thanh toán dịch vụ: lượt mua mẫu (mã MAU_..., không qua ZaloPay) không tính vào doanh thu và
 * thống kê. Additive: bản ghi giữ nguyên, chỉ thêm cột; rollback bỏ cột.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_payments', function (Blueprint $table): void {
            $table->boolean('is_sample')->default(false)->after('gateway_app_time');
        });
        DB::table('service_payments')->where('transaction_reference', 'like', 'MAU\_%')->update(['is_sample' => true]);
    }

    public function down(): void
    {
        Schema::table('service_payments', function (Blueprint $table): void {
            $table->dropColumn('is_sample');
        });
    }
};
