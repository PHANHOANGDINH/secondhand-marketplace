<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The advisor chatbot's search index: one row per sold item of a completed order, as an anonymised text
// (product, category, condition, price, shop, month; never the buyer) and its embedding vector (float32, packed).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advisor_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_item_id')->unique()->constrained('order_items')->restrictOnDelete()->restrictOnUpdate();
            $table->text('content');
            $table->char('content_hash', 64);
            $table->string('model', 80);
            $table->unsignedSmallInteger('dimensions');
            $table->binary('embedding');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        DB::statement('ALTER TABLE `advisor_documents` ADD CONSTRAINT `advisor_documents_dimensions_check` CHECK (dimensions BETWEEN 1 AND 4096)');
    }

    public function down(): void
    {
        Schema::dropIfExists('advisor_documents');
    }
};
