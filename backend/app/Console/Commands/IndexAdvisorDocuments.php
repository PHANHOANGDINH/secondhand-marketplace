<?php

namespace App\Console\Commands;

use App\Services\AdvisorIndexService;
use App\Services\GeminiClient;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Lệnh định kỳ: cập nhật chỉ mục tìm kiếm của chatbot.
 *
 * Keeps the advisor's search index in step with completed orders (new, changed or refunded items).
 */
class IndexAdvisorDocuments extends Command
{
    protected $signature = 'advisor:index {--limit=200 : Most items to embed in one run}';

    protected $description = 'Embed sold items, public listings and upcoming auctions for the advisor chatbot';

    public function handle(AdvisorIndexService $index, GeminiClient $gemini): int
    {
        if (! $gemini->configured()) {
            $this->info('Advisor index skipped: GEMINI_API_KEY is not set.');

            return self::SUCCESS;
        }
        try {
            $result = $index->sync(max(1, (int) $this->option('limit')));
        } catch (RuntimeException $exception) {
            $this->error('Advisor index failed: '.$exception->getMessage());

            return self::FAILURE;
        }
        $this->info("Advisor index: {$result['added']} added, {$result['updated']} updated, {$result['removed']} removed, {$result['pending']} waiting.");

        return self::SUCCESS;
    }
}
