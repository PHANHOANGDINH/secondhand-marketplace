<?php

use App\Services\AssistantMessages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Opening an auction takes a credit: every shop has one free a month (Vietnam time, not carried over), more are
// bought one at a time (package type AUCTION, used within duration_days of payment). auction_credits holds both:
// a FREE row per shop and month, a PAID row per purchase. auction_id is the auction that used it; an auction
// cancelled before it opened gives it back (auction_id NULL again). A refunded purchase revokes its credit.
// Passi's bubble that offers another listing after the last one went unanswered: assistant_nudges type product_spotlight.
return new class extends Migration
{
    private const NUDGES = ['product_dwell', 'search_empty', 'price_hint', 'outbid', 'price_drop', 'low_stock', 'cart_abandoned', 'fee_due', 'fee_threshold', 'new_in_category',
        'greet_new', 'greet_return', 'greet_offers', 'greet_auctions', 'auction_upcoming', 'auction_ending', 'auction_reminder', 'auction_opened', 'cart_combine', 'deposit_low', 'auction_spotlight', 'service_bump'];

    private const TYPES = ['BUMP', 'PRIORITY', 'HIGHLIGHT', 'PRO_SHOP'];

    private const TEMPLATES = ['product_spotlight', 'product_spotlight.sponsored'];

    public function up(): void
    {
        Schema::table('service_packages', function (Blueprint $table): void {
            $table->enum('type', [...self::TYPES, 'AUCTION'])->change();
        });
        $now = now()->format('Y-m-d H:i:s.u');
        DB::table('service_packages')->insertOrIgnore(['code' => 'AUCTION_1', 'name' => 'Thêm 1 phiên đấu giá', 'type' => 'AUCTION', 'price' => '20000.00', 'duration_days' => 30,
            'bump_count' => null, 'benefits' => "Mở thêm 1 phiên đấu giá ngoài lượt miễn phí mỗi tháng\nDùng trong 30 ngày kể từ khi thanh toán\nPhiên bị hủy trước giờ mở thì được trả lại lượt",
            'is_active' => true, 'sort_order' => 70, 'created_at' => $now, 'updated_at' => $now]);

        Schema::create('auction_credits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->restrictOnDelete()->restrictOnUpdate();
            $table->enum('kind', ['FREE', 'PAID']);
            $table->char('month', 7)->nullable();
            $table->foreignId('service_purchase_id')->nullable()->unique()->constrained('service_purchases')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('expires_at', 6)->nullable();
            $table->foreignId('auction_id')->nullable()->unique()->constrained('auctions')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('used_at', 6)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['shop_id', 'month']);
            $table->index(['shop_id', 'kind', 'expires_at']);
        });
        DB::statement("ALTER TABLE `auction_credits` ADD CONSTRAINT `auction_credits_check` CHECK ((kind = 'FREE' AND month IS NOT NULL AND service_purchase_id IS NULL AND expires_at IS NULL)
            OR (kind = 'PAID' AND month IS NULL AND service_purchase_id IS NOT NULL AND expires_at IS NOT NULL))");

        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->enum('type', [...self::NUDGES, 'product_spotlight'])->change();
        });
        // Its words, editable at /admin/content like the others.
        foreach (self::TEMPLATES as $code) {
            $entry = AssistantMessages::defaults()[$code];
            DB::table('assistant_templates')->insertOrIgnore(['code' => $code, 'message' => $entry['message'],
                'replies' => json_encode(AssistantMessages::editable($entry['replies']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'created_at' => $now, 'updated_at' => $now]);
        }
        Cache::forget(AssistantMessages::CACHE);
    }

    public function down(): void
    {
        // Rows the former schema cannot hold.
        DB::table('assistant_templates')->whereIn('code', self::TEMPLATES)->delete();
        DB::table('assistant_switches')->where('type', 'product_spotlight')->delete();
        Cache::forget(AssistantMessages::CACHE);
        DB::table('assistant_nudges')->where('type', 'product_spotlight')->delete();
        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->enum('type', self::NUDGES)->change();
        });
        Schema::dropIfExists('auction_credits');
        $packages = DB::table('service_packages')->where('type', 'AUCTION')->pluck('id');
        $purchases = DB::table('service_purchases')->whereIn('service_package_id', $packages)->get(['id', 'payment_id']);
        DB::table('service_refunds')->whereIn('service_purchase_id', $purchases->pluck('id'))->delete();
        DB::table('service_purchases')->whereIn('id', $purchases->pluck('id'))->delete();
        DB::table('service_payments')->whereIn('id', $purchases->pluck('payment_id'))->delete();
        DB::table('service_packages')->whereIn('id', $packages)->delete();
        Schema::table('service_packages', function (Blueprint $table): void {
            $table->enum('type', self::TYPES)->change();
        });
    }
};
