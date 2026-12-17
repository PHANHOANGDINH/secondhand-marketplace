<?php

namespace App\Console\Commands;

use App\Services\AssistantNudgeService;
use App\Services\AuctionReminderService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: nhắc phiên đấu giá ("Nhắc tôi") và mời phiên quan tâm sắp kết thúc. */
class NudgeAuctions extends Command
{
    protected $signature = 'assistant:auctions {--limit=500 : Maximum reminders and nudges per invocation}';

    protected $description = 'Send "Nhắc tôi" auction reminders and invite people to auctions about to end';

    public function handle(AuctionReminderService $reminders, AssistantNudgeService $nudges): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 5000.');

            return self::INVALID;
        }
        $this->info('Auction reminders: '.$reminders->send($limit).' sent, '.$nudges->auctionsEnding($limit).' ending soon.');

        return self::SUCCESS;
    }
}
