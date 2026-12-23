<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hai gói Cửa hàng Pro dài hơn, rẻ hơn tính theo tháng: 90 ngày 549.000 ₫ (-8%) và 180 ngày 999.000 ₫ (-16%), cùng 5 lượt
 * đẩy tin miễn phí mỗi tháng như gói 30 ngày.
 *
 * Additive data only: a code already there (an administrator made it) is left as it is. Administrators change the
 * packages afterwards in /admin/content.
 */
return new class extends Migration
{
    private const BENEFITS = "Nhãn “Cửa hàng Pro” trên gian hàng và tin đăng\nTrang gian hàng có ảnh bìa và phần giới thiệu\nBáo cáo lượt xem, lượt nhấp theo từng tin";

    /** [code, name, price, days, extra benefit line, sort_order] (PRO_30 is 60, AUCTION_1 70). */
    private const PACKAGES = [
        ['PRO_90', 'Cửa hàng Pro 90 ngày', '549000.00', 90, 'Tương đương 183.000 ₫ mỗi tháng, rẻ hơn 8% so với gói 30 ngày', 62],
        ['PRO_180', 'Cửa hàng Pro 180 ngày', '999000.00', 180, 'Tương đương 166.500 ₫ mỗi tháng, rẻ hơn 16% so với gói 30 ngày', 64],
    ];

    public function up(): void
    {
        $now = now()->format('Y-m-d H:i:s.u');
        foreach (self::PACKAGES as [$code, $name, $price, $days, $saving, $order]) {
            DB::table('service_packages')->insertOrIgnore(['code' => $code, 'name' => $name, 'type' => 'PRO_SHOP', 'price' => $price, 'duration_days' => $days,
                'bump_count' => null, 'free_bumps_per_month' => 5, 'benefits' => self::BENEFITS."\n".$saving, 'is_active' => true, 'sort_order' => $order,
                'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // Exactly these rows, unless one was bought: a purchase keeps its package.
        DB::table('service_packages')->whereIn('code', array_column(self::PACKAGES, 0))
            ->whereNotIn('id', DB::table('service_purchases')->select('service_package_id'))->delete();
    }
};
