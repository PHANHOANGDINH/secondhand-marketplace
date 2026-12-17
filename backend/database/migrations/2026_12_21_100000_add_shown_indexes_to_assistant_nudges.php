<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Passi chủ động: tra lời mời đã hiện theo người dùng hoặc khách, loại và thời điểm hiện.
 *
 * Additive: two indexes on assistant_nudges for the "shown" lookups (rates, rests by kind). The table keeps its
 * name (the spec's passi_nudges); nothing else changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->index(['user_id', 'type', 'shown_at'], 'assistant_nudges_user_type_shown_index');
            $table->index(['guest_key', 'type', 'shown_at'], 'assistant_nudges_guest_type_shown_index');
        });
    }

    public function down(): void
    {
        Schema::table('assistant_nudges', function (Blueprint $table): void {
            $table->dropIndex('assistant_nudges_guest_type_shown_index');
            $table->dropIndex('assistant_nudges_user_type_shown_index');
        });
    }
};
