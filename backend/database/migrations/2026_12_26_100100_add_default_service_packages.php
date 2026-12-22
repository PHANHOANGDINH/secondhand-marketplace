<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The first packages on sale. Administrators change names, prices, days and benefits afterwards (/admin/content).
return new class extends Migration
{
    private const PACKAGES = [
        ['BUMP_1', 'Đẩy tin 1 lần', 'BUMP', '10000.00', null, 1, 'Đưa tin lên đầu danh mục ngay khi thanh toán xong'],
        ['BUMP_3', 'Gói đẩy tin 3 lần trong 3 ngày', 'BUMP', '25000.00', 3, 3, "Đưa tin lên đầu danh mục ngay khi thanh toán xong\nTự đẩy lại mỗi 24 giờ, đủ 3 lần"],
        ['PRIORITY_3', 'Tin Ưu Tiên 3 ngày', 'PRIORITY', '30000.00', 3, null, "Hiện ở vùng “Tin ưu tiên” đầu danh sách và kết quả tìm kiếm\nCó nhãn “Ưu tiên” trên tin"],
        ['PRIORITY_7', 'Tin Ưu Tiên 7 ngày', 'PRIORITY', '60000.00', 7, null, "Hiện ở vùng “Tin ưu tiên” đầu danh sách và kết quả tìm kiếm\nCó nhãn “Ưu tiên” trên tin"],
        ['HIGHLIGHT_7', 'Tin Nổi Bật 7 ngày', 'HIGHLIGHT', '50000.00', 7, null, "Thẻ tin có khung nổi bật và ảnh lớn hơn\nCó nhãn “Nổi bật” trên tin"],
        ['PRO_30', 'Cửa hàng Pro 30 ngày', 'PRO_SHOP', '199000.00', 30, null, "Nhãn “Cửa hàng Pro” trên gian hàng và tin đăng\nTrang gian hàng có ảnh bìa và phần giới thiệu\nBáo cáo lượt xem, lượt nhấp theo từng tin"],
    ];

    public function up(): void
    {
        $now = now()->format('Y-m-d H:i:s.u');
        foreach (self::PACKAGES as $index => [$code, $name, $type, $price, $days, $bumps, $benefits]) {
            DB::table('service_packages')->insertOrIgnore(['code' => $code, 'name' => $name, 'type' => $type, 'price' => $price, 'duration_days' => $days, 'bump_count' => $bumps,
                'benefits' => $benefits, 'is_active' => true, 'sort_order' => ($index + 1) * 10, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // Exactly these rows. One already bought is held by its purchase: it goes with the tables (the migration before).
        DB::table('service_packages')->whereIn('code', array_column(self::PACKAGES, 0))
            ->whereNotIn('id', DB::table('service_purchases')->select('service_package_id'))->delete();
    }
};
