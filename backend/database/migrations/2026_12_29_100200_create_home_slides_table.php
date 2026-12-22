<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Các slide của dải chạy dưới ô tìm kiếm trang chủ, do quản trị viên sửa ở /admin/content (thay cho banner ảnh).
// The three messages that were written in HomePromoBanner.vue are the first rows. home_banners stays as it is: no longer
// read or written.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_slides', function (Blueprint $table): void {
            $table->id();
            $table->string('eyebrow', 60);
            $table->string('title', 120);
            $table->string('text', 200);
            $table->string('icon', 30);
            $table->enum('tone', ['band', 'auction', 'primary']);
            // At most three small items beside the words: [{icon, text}].
            $table->json('points');
            $table->string('cta', 40);
            $table->string('link', 500);
            $table->unsignedInteger('sort_order')->default(0);
            $table->dateTime('starts_at', 6)->nullable();
            $table->dateTime('ends_at', 6)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        $now = now()->format('Y-m-d H:i:s.u');
        $points = fn (array $rows): string => json_encode(array_map(fn (array $row): array => ['icon' => $row[0], 'text' => $row[1]], $rows), JSON_UNESCAPED_UNICODE);
        DB::table('home_slides')->insert([
            ['eyebrow' => 'Đăng tin miễn phí', 'title' => 'Đăng là hiện ngay, không chờ duyệt', 'text' => 'Chụp ảnh, đặt giá, bấm Đăng bán: người mua gần bạn thấy liền.',
                'icon' => 'upload', 'tone' => 'band', 'points' => $points([['image', 'Chụp ảnh món đồ'], ['tag', 'Đặt giá bạn muốn'], ['bolt', 'Bấm Đăng bán là hiện ngay']]),
                'cta' => 'Đăng tin', 'link' => '/?quick-listing=1', 'sort_order' => 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['eyebrow' => 'Sàn đấu giá', 'title' => 'Phiên đấu giá đang chạy, trả giá trực tiếp', 'text' => 'Giá cập nhật theo thời gian thực; thắng phiên là thanh toán ngay.',
                'icon' => 'gavel', 'tone' => 'auction', 'points' => $points([['clock', 'Giá cập nhật theo thời gian thực'], ['gavel', 'Trả giá trực tiếp trong phiên'], ['wallet', 'Thắng phiên là thanh toán ngay']]),
                'cta' => 'Vào sàn đấu giá', 'link' => '/auctions', 'sort_order' => 20, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['eyebrow' => 'Mua bán an toàn', 'title' => 'Thanh toán qua giỏ hàng: ZaloPay hoặc COD', 'text' => 'Không chuyển khoản riêng cho người bán; thấy tin đáng ngờ, báo cáo một chạm.',
                'icon' => 'shield', 'tone' => 'primary', 'points' => $points([['cart', 'Thanh toán qua giỏ hàng'], ['wallet', 'ZaloPay hoặc COD'], ['flag', 'Báo cáo tin đáng ngờ một chạm']]),
                'cta' => 'Xem tin mới', 'link' => '/products?sort=newest', 'sort_order' => 30, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
        Cache::forget('content.site');
    }

    public function down(): void
    {
        Schema::dropIfExists('home_slides');
        Cache::forget('content.site');
    }
};
