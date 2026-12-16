<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Passi's proactive suggestions (a small bubble by the chat button) and what the user did with each: shown,
// clicked (the chat opened with the question), dismissed (closed or "Để sau": that type rests for 24 hours).
// users.proactive_suggestions: the account switch that turns them off.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_nudges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['product_dwell', 'search_empty', 'price_hint', 'outbid', 'price_drop', 'low_stock', 'cart_abandoned', 'fee_due', 'fee_threshold', 'new_in_category']);
            $table->json('payload');
            // One nudge per event (a bid, a price change, a cart state): the same key is not sent twice in 24 hours.
            $table->string('dedupe_key', 191)->nullable();
            $table->dateTime('shown_at', 6)->nullable();
            $table->dateTime('clicked_at', 6)->nullable();
            $table->dateTime('dismissed_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['user_id', 'type', 'created_at']);
            $table->index(['user_id', 'dismissed_at']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('proactive_suggestions')->default(true)->after('must_change_password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('proactive_suggestions');
        });
        Schema::dropIfExists('assistant_nudges');
    }
};
