<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// People following an auction: reminded before it starts and before it ends.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auction_watchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('auction_id')->constrained('auctions')->cascadeOnDelete()->restrictOnUpdate();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete()->restrictOnUpdate();
            $table->dateTime('start_reminded_at', 6)->nullable();
            $table->dateTime('end_reminded_at', 6)->nullable();
            $table->unique(['auction_id', 'user_id']);
            $table->index(['user_id', 'created_at', 'id']);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auction_watchers');
    }
};
