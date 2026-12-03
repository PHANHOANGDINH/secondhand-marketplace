<?php

namespace App\Console\Commands;

use App\Services\AuctionWatchService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: nhắc người theo dõi phiên đấu giá. */
class RemindAuctionWatchers extends Command
{
    protected $signature = 'auctions:remind-watchers {--limit=500 : Maximum reminders per invocation}';

    protected $description = 'Remind followers shortly before an auction starts and before it ends';

    public function handle(AuctionWatchService $watch): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 5000.');

            return self::INVALID;
        }
        $this->info('Reminders sent: '.$watch->remind($limit));

        return self::SUCCESS;
    }
}
