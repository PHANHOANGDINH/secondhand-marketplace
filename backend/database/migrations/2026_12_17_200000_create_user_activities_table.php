<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The last ten things each signed-in user did (UserActivityService keeps at most ten rows per user), recorded at
// once, for "Gợi ý cho bạn". product_views and search_logs stay: the main recommendations still read them.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('action', ['view_product', 'view_shop', 'search', 'add_to_cart']);
            // A product (view_product, add_to_cart) or a shop (view_shop); null for search.
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('keyword', 100)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activities');
    }
};
