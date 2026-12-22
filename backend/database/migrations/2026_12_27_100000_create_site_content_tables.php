<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Content administrators edit in /admin/content: information pages (every save keeps a revision), home banners, the
// announcement line, questions and answers, Passi's words and which invitations are on.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('title', 160);
            $table->mediumText('body');
            $table->boolean('is_published')->default(true);
            $this->edited($table);
        });
        Schema::create('content_page_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_page_id')->constrained('content_pages')->cascadeOnDelete();
            $table->string('title', 160);
            $table->mediumText('body');
            $table->foreignId('edited_by')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('created_at', 6);
            $table->index(['content_page_id', 'id']);
        });
        Schema::create('home_banners', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 160);
            $table->string('image_path');
            $table->string('link', 500)->nullable();
            $this->scheduled($table);
            $table->unsignedInteger('sort_order')->default(0);
            $this->edited($table);
            $table->index(['is_active', 'sort_order', 'id']);
        });
        Schema::create('site_announcements', function (Blueprint $table): void {
            $table->id();
            $table->string('message', 300);
            $table->string('link', 500)->nullable();
            $this->scheduled($table);
            $this->edited($table);
        });
        Schema::create('faq_items', function (Blueprint $table): void {
            $table->id();
            $table->string('group_name', 80);
            $table->string('question', 300);
            $table->text('answer');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $this->edited($table);
            $table->index(['is_active', 'sort_order', 'id']);
        });
        Schema::create('assistant_templates', function (Blueprint $table): void {
            $table->id();
            // One sentence set of Passi, e.g. "product_dwell.live" (AssistantMessages).
            $table->string('code', 60)->unique();
            $table->text('message');
            $table->json('replies');
            $this->edited($table);
        });
        Schema::create('assistant_switches', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 40)->unique();
            $table->boolean('is_enabled')->default(true);
            $this->edited($table);
        });
    }

    private function edited(Blueprint $table): void
    {
        $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
        $table->dateTime('created_at', 6);
        $table->dateTime('updated_at', 6);
    }

    private function scheduled(Blueprint $table): void
    {
        $table->dateTime('starts_at', 6)->nullable();
        $table->dateTime('ends_at', 6)->nullable();
        $table->boolean('is_active')->default(true);
    }

    public function down(): void
    {
        foreach (['assistant_switches', 'assistant_templates', 'faq_items', 'site_announcements', 'home_banners', 'content_page_revisions', 'content_pages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
