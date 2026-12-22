<?php

use App\Services\AssistantMessages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The six information pages, the first questions and answers and Passi's words, as they were written in the code.
return new class extends Migration
{
    public function up(): void
    {
        $now = now()->format('Y-m-d H:i:s.u');
        $stamp = ['created_at' => $now, 'updated_at' => $now];
        foreach (require database_path('content/pages.php') as $slug => [$title, $body]) {
            DB::table('content_pages')->insertOrIgnore(['slug' => $slug, 'title' => $title, 'body' => $body, 'is_published' => true, ...$stamp]);
            $id = DB::table('content_pages')->where('slug', $slug)->value('id');
            DB::table('content_page_revisions')->insert(['content_page_id' => $id, 'title' => $title, 'body' => $body, 'created_at' => $now]);
        }
        foreach (require database_path('content/faqs.php') as $index => [$group, $question, $answer]) {
            DB::table('faq_items')->insert(['group_name' => $group, 'question' => $question, 'answer' => $answer, 'sort_order' => ($index + 1) * 10, 'is_active' => true, ...$stamp]);
        }
        foreach (AssistantMessages::defaults() as $code => $entry) {
            DB::table('assistant_templates')->insertOrIgnore(['code' => $code, 'message' => $entry['message'], 'replies' => json_encode(AssistantMessages::editable($entry['replies']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), ...$stamp]);
        }
    }

    public function down(): void
    {
        // The tables hold nothing older than this migration and go with the migration before.
        $pages = DB::table('content_pages')->whereIn('slug', array_keys(require database_path('content/pages.php')))->pluck('id');
        DB::table('content_page_revisions')->whereIn('content_page_id', $pages)->delete();
        DB::table('content_pages')->whereIn('id', $pages)->delete();
        DB::table('faq_items')->whereIn('question', array_column(require database_path('content/faqs.php'), 1))->delete();
        DB::table('assistant_templates')->whereIn('code', array_keys(AssistantMessages::defaults()))->delete();
    }
};
