<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Photos and a video in chat messages. Files are private: served only to the two people in the conversation.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('messages')->cascadeOnDelete()->restrictOnUpdate();
            $table->string('kind', 8);
            $table->string('path', 255);
            $table->string('mime_type', 50);
            $table->unsignedBigInteger('size');
            $table->index(['message_id', 'id']);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        DB::statement("ALTER TABLE `message_attachments` ADD CONSTRAINT `message_attachments_kind_check` CHECK (`kind` IN ('IMAGE', 'VIDEO'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('message_attachments');
    }
};
