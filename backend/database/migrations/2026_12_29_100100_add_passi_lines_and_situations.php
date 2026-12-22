<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Câu chữ của Passi do quản trị viên thêm (AssistantMessages):
// - assistant_templates.is_enabled: each line has its own switch; a situation with several lines picks one of the lines
//   that are on. Lines an administrator adds have codes such as "greet_new#2".
// - assistant_templates.replies_custom: the quick replies were saved whole (label and what the reply does); otherwise
//   only their words are stored and what they do comes from database/content/assistant_messages.php.
// - assistant_situations: situations an administrator creates (a page, seconds of waiting, who sees it, from when to
//   when); their lines are "custom_{id}" and "custom_{id}#n". assistant_nudges type "custom" carries the situation id.
return new class extends Migration
{
    private const NUDGES = ['product_dwell', 'search_empty', 'price_hint', 'outbid', 'price_drop', 'low_stock', 'cart_abandoned', 'fee_due', 'fee_threshold', 'new_in_category',
        'greet_new', 'greet_return', 'greet_offers', 'greet_auctions', 'auction_upcoming', 'auction_ending', 'auction_reminder', 'auction_opened', 'cart_combine', 'deposit_low', 'auction_spotlight', 'service_bump',
        'product_spotlight'];

    public function up(): void
    {
        Schema::create('assistant_situations', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->enum('page', ['ANY', 'HOME', 'PRODUCTS', 'PRODUCT', 'AUCTIONS', 'CART']);
            $table->unsignedSmallInteger('delay_seconds');
            $table->enum('audience', ['ALL', 'USERS', 'GUESTS']);
            $table->dateTime('starts_at', 6)->nullable();
            $table->dateTime('ends_at', 6)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        Schema::table('assistant_templates', function (Blueprint $table): void {
            $table->boolean('is_enabled')->default(true)->after('replies');
            $table->boolean('replies_custom')->default(false)->after('is_enabled');
            $table->foreignId('assistant_situation_id')->nullable()->after('code')->constrained('assistant_situations')->cascadeOnDelete()->restrictOnUpdate();
        });
        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->enum('type', [...self::NUDGES, 'custom'])->change();
        });
        Cache::forget('content.assistant');
        Cache::forget('content.site');
    }

    public function down(): void
    {
        DB::table('assistant_nudges')->where('type', 'custom')->delete();
        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->enum('type', self::NUDGES)->change();
        });
        // Lines an administrator added and the situations' lines go; a first line whose replies were saved whole goes back
        // to the words of the first written replies (what the code before this migration reads, reply by reply).
        DB::table('assistant_templates')->where(fn ($q) => $q->where('code', 'like', '%#%')->orWhereNotNull('assistant_situation_id'))->delete();
        $defaults = require database_path('content/assistant_messages.php');
        foreach (DB::table('assistant_templates')->where('replies_custom', true)->get(['id', 'code']) as $row) {
            $replies = array_map(fn (array $reply): array => array_intersect_key($reply, ['label' => 1, 'ask' => 1]), $defaults[$row->code]['replies'] ?? []);
            DB::table('assistant_templates')->where('id', $row->id)->update(['replies' => json_encode($replies, JSON_UNESCAPED_UNICODE)]);
        }
        Schema::table('assistant_templates', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('assistant_situation_id');
            $table->dropColumn(['is_enabled', 'replies_custom']);
        });
        Schema::dropIfExists('assistant_situations');
        Cache::forget('content.assistant');
        Cache::forget('content.site');
    }
};
