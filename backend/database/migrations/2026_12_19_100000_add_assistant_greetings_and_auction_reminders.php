<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Passi greets visitors too: a nudge belongs to an account or to a guest key kept in the browser, and to the browser
// session it was shown in (one greeting and three invitations a session). New nudge types: greetings, auctions about
// to open or end, reminders asked for with "Nhắc tôi", the cart and the deposit. auction_reminders: "Nhắc tôi" on an
// auction about to open, sent 15 minutes before and when it opens, once each.
return new class extends Migration
{
    private const OLD_TYPES = ['product_dwell', 'search_empty', 'price_hint', 'outbid', 'price_drop', 'low_stock', 'cart_abandoned', 'fee_due', 'fee_threshold', 'new_in_category'];

    private const NEW_TYPES = ['greet_new', 'greet_return', 'greet_offers', 'greet_auctions', 'auction_upcoming', 'auction_ending', 'auction_reminder', 'auction_opened', 'cart_combine', 'deposit_low'];

    public function up(): void
    {
        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
        });
        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->enum('type', [...self::OLD_TYPES, ...self::NEW_TYPES])->change();
            $table->string('guest_key', 64)->nullable()->after('user_id');
            $table->string('session_key', 64)->nullable()->after('guest_key');
            $table->index(['guest_key', 'type', 'created_at']);
            $table->index(['session_key', 'type']);
        });
        DB::statement('ALTER TABLE assistant_nudges ADD CONSTRAINT assistant_nudges_owner_check CHECK (user_id IS NOT NULL OR guest_key IS NOT NULL)');

        Schema::create('auction_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('auction_id')->constrained()->cascadeOnDelete();
            // 15 minutes before the start (or at once when asked later than that).
            $table->dateTime('remind_at', 6);
            $table->dateTime('sent_at', 6)->nullable();
            // The second reminder, when the auction opens.
            $table->dateTime('opened_sent_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['user_id', 'auction_id']);
            $table->index(['sent_at', 'remind_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auction_reminders');
        DB::statement('ALTER TABLE assistant_nudges DROP CHECK assistant_nudges_owner_check');
        // Rows the former schema cannot hold: guests' nudges and the new types.
        DB::table('assistant_nudges')->whereNull('user_id')->orWhereIn('type', self::NEW_TYPES)->delete();
        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->dropIndex(['guest_key', 'type', 'created_at']);
            $table->dropIndex(['session_key', 'type']);
            $table->dropColumn(['guest_key', 'session_key']);
            $table->enum('type', self::OLD_TYPES)->change();
            $table->dropForeign(['user_id']);
        });
        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
