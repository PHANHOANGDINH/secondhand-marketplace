<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Passi introduces auctions on its own: a new invitation type, auction_spotlight (the auction running now that ends
// soonest, or the next one opening within 24 hours), asked for by the home and listing pages.
return new class extends Migration
{
    private const TYPES = ['product_dwell', 'search_empty', 'price_hint', 'outbid', 'price_drop', 'low_stock', 'cart_abandoned', 'fee_due', 'fee_threshold', 'new_in_category',
        'greet_new', 'greet_return', 'greet_offers', 'greet_auctions', 'auction_upcoming', 'auction_ending', 'auction_reminder', 'auction_opened', 'cart_combine', 'deposit_low'];

    public function up(): void
    {
        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->enum('type', [...self::TYPES, 'auction_spotlight'])->change();
        });
    }

    public function down(): void
    {
        // Rows the former schema cannot hold.
        DB::table('assistant_nudges')->where('type', 'auction_spotlight')->delete();
        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->enum('type', self::TYPES)->change();
        });
    }
};
