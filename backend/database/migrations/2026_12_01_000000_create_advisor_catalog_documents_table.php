<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The advisor's index of what can be bought now: public listings (PRODUCT) and upcoming or live auctions (AUCTION).
// Only the stable text is embedded (name, category, condition, description); prices and stock are read fresh
// when answering, so a stale row can never quote an old price.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advisor_catalog_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('source_type', 8);
            $table->unsignedBigInteger('source_id');
            $table->text('content');
            $table->char('content_hash', 64);
            $table->string('model', 80);
            $table->unsignedSmallInteger('dimensions');
            $table->binary('embedding');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['source_type', 'source_id']);
        });
        DB::statement("ALTER TABLE `advisor_catalog_documents` ADD CONSTRAINT `advisor_catalog_documents_type_check` CHECK (`source_type` IN ('PRODUCT', 'AUCTION'))");
        DB::statement('ALTER TABLE `advisor_catalog_documents` ADD CONSTRAINT `advisor_catalog_documents_dimensions_check` CHECK (dimensions BETWEEN 1 AND 4096)');
    }

    public function down(): void
    {
        Schema::dropIfExists('advisor_catalog_documents');
    }
};
