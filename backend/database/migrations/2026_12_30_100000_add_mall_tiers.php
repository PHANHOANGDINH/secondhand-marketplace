<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cửa hàng Pro thành gian hàng Mall ba hạng: Đồng, Bạc, Vàng.
 *
 * - service_packages.mall_tier and listing_boosts.mall_tier (PRO_SHOP only; the type stays PRO_SHOP). The three Pro
 *   packages become Mall Đồng 30/90/180 days, and the Pro shops running now are Mall Đồng until they end.
 * - Six packages: Mall Bạc and Mall Vàng for 30, 90 and 180 days (the longer ones 8% and 16% cheaper a month).
 * - auction_credits.slot: a Mall Bạc or Vàng shop gets more than one free auction a month (one row per slot).
 *
 * down() puts the Pro names back and removes the new packages unless one was bought, the extra free credits that
 * were not used, and the columns.
 */
return new class extends Migration
{
    private const TIERS = ['BRONZE', 'SILVER', 'GOLD'];

    private const PRO = "Nhãn “Cửa hàng Pro” trên gian hàng và tin đăng\nTrang gian hàng có ảnh bìa và phần giới thiệu\nBáo cáo lượt xem, lượt nhấp theo từng tin";

    /** [code, Pro name, saving line, Mall Đồng sort order, Pro sort order]. */
    private const BRONZE = [
        ['PRO_30', 'Cửa hàng Pro 30 ngày', null, 60, 60],
        ['PRO_90', 'Cửa hàng Pro 90 ngày', 'Tương đương 183.000 ₫ mỗi tháng, rẻ hơn 8% so với gói 30 ngày', 61, 62],
        ['PRO_180', 'Cửa hàng Pro 180 ngày', 'Tương đương 166.500 ₫ mỗi tháng, rẻ hơn 16% so với gói 30 ngày', 62, 64],
    ];

    /** [code, tier, price, days, free bumps a month, saving line, sort order]. */
    private const NEW = [
        ['MALL_SILVER_30', 'SILVER', '399000.00', 30, 15, null, 63],
        ['MALL_SILVER_90', 'SILVER', '1098000.00', 90, 15, 'Tương đương 366.000 ₫ mỗi tháng, rẻ hơn 8% so với gói 30 ngày', 64],
        ['MALL_SILVER_180', 'SILVER', '2010000.00', 180, 15, 'Tương đương 335.000 ₫ mỗi tháng, rẻ hơn 16% so với gói 30 ngày', 65],
        ['MALL_GOLD_30', 'GOLD', '699000.00', 30, 30, null, 66],
        ['MALL_GOLD_90', 'GOLD', '1929000.00', 90, 30, 'Tương đương 643.000 ₫ mỗi tháng, rẻ hơn 8% so với gói 30 ngày', 67],
        ['MALL_GOLD_180', 'GOLD', '3522000.00', 180, 30, 'Tương đương 587.000 ₫ mỗi tháng, rẻ hơn 16% so với gói 30 ngày', 68],
    ];

    public static function benefits(string $tier): string
    {
        return match ($tier) {
            'BRONZE' => "Nhãn “Mall Đồng” trên gian hàng và tin đăng\nTrang gian hàng có ảnh bìa và phần giới thiệu\nBáo cáo lượt xem, lượt nhấp theo từng tin\n5 lượt đẩy tin miễn phí mỗi tháng",
            'SILVER' => "Nhãn “Mall Bạc” trên gian hàng và tin đăng\nTin xếp trên tin của gian hàng thường và Mall Đồng\nTrang gian hàng có ảnh bìa, phần giới thiệu và báo cáo theo tin\n15 lượt đẩy tin miễn phí mỗi tháng\nThêm 1 phiên đấu giá miễn phí mỗi tháng",
            'GOLD' => "Nhãn “Mall Vàng” trên gian hàng và tin đăng\nTin xếp trên mọi gian hàng khác, Passi giới thiệu trước\nTrang gian hàng có ảnh bìa, phần giới thiệu và báo cáo theo tin\n30 lượt đẩy tin miễn phí mỗi tháng\nThêm 3 phiên đấu giá miễn phí mỗi tháng",
        };
    }

    public function up(): void
    {
        Schema::table('service_packages', function (Blueprint $table): void {
            $table->enum('mall_tier', self::TIERS)->nullable()->after('type');
        });
        Schema::table('listing_boosts', function (Blueprint $table): void {
            $table->enum('mall_tier', self::TIERS)->nullable()->after('type');
            $table->index(['shop_id', 'type', 'status', 'mall_tier'], 'listing_boosts_mall_index');
        });
        Schema::table('auction_credits', function (Blueprint $table): void {
            $table->unsignedTinyInteger('slot')->default(0)->after('month');
        });
        Schema::table('auction_credits', function (Blueprint $table): void {
            $table->unique(['shop_id', 'month', 'slot']);
        });
        Schema::table('auction_credits', function (Blueprint $table): void {
            $table->dropUnique(['shop_id', 'month']);
        });

        $now = now()->format('Y-m-d H:i:s.u');
        // updated_at is left alone: the rename is the platform's, and down() puts the rows back exactly.
        foreach (self::BRONZE as [$code, , $saving, $order]) {
            $days = (int) substr($code, 4);
            DB::table('service_packages')->where('code', $code)->update(['mall_tier' => 'BRONZE', 'name' => "Mall Đồng {$days} ngày",
                'benefits' => self::benefits('BRONZE').($saving ? "\n".$saving : ''), 'sort_order' => $order]);
        }
        $names = ['SILVER' => 'Mall Bạc', 'GOLD' => 'Mall Vàng'];
        foreach (self::NEW as [$code, $tier, $price, $days, $bumps, $saving, $order]) {
            DB::table('service_packages')->insertOrIgnore(['code' => $code, 'name' => "{$names[$tier]} {$days} ngày", 'type' => 'PRO_SHOP', 'mall_tier' => $tier,
                'price' => $price, 'duration_days' => $days, 'bump_count' => null, 'free_bumps_per_month' => $bumps,
                'benefits' => self::benefits($tier).($saving ? "\n".$saving : ''), 'is_active' => true, 'sort_order' => $order, 'created_at' => $now, 'updated_at' => $now]);
        }
        // Any other Pro package an administrator made, and every Pro shop bought so far: Mall Đồng.
        DB::table('service_packages')->where('type', 'PRO_SHOP')->whereNull('mall_tier')->update(['mall_tier' => 'BRONZE']);
        DB::table('listing_boosts')->where('type', 'PRO_SHOP')->whereNull('mall_tier')->update(['mall_tier' => 'BRONZE']);
    }

    public function down(): void
    {
        DB::table('service_packages')->whereIn('code', array_column(self::NEW, 0))
            ->whereNotIn('id', DB::table('service_purchases')->select('service_package_id'))->delete();
        foreach (self::BRONZE as [$code, $name, $saving, , $order]) {
            DB::table('service_packages')->where('code', $code)->update(['name' => $name, 'benefits' => self::PRO.($saving ? "\n".$saving : ''), 'sort_order' => $order]);
        }
        // Only the first free credit of a month survives the old unique key; extra ones not used go.
        DB::table('auction_credits')->where('slot', '>', 0)->whereNull('auction_id')->delete();
        Schema::table('auction_credits', function (Blueprint $table): void {
            $table->unique(['shop_id', 'month']);
        });
        Schema::table('auction_credits', function (Blueprint $table): void {
            $table->dropUnique(['shop_id', 'month', 'slot']);
            $table->dropColumn('slot');
        });
        Schema::table('listing_boosts', function (Blueprint $table): void {
            $table->dropIndex('listing_boosts_mall_index');
            $table->dropColumn('mall_tier');
        });
        Schema::table('service_packages', function (Blueprint $table): void {
            $table->dropColumn('mall_tier');
        });
    }
};
