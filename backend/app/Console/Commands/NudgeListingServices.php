<?php

namespace App\Console\Commands;

use App\Services\AssistantNudgeService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: Passi mời đẩy tin cho tin đăng lâu mà ít người xem. */
class NudgeListingServices extends Command
{
    protected $signature = 'assistant:services {--limit=200 : Maximum invitations}';

    protected $description = 'Invite sellers to bump an old listing few people look at';

    public function handle(AssistantNudgeService $nudges): int
    {
        $this->info('Sent '.$nudges->quietListings(max(1, (int) $this->option('limit'))).' invitations.');

        return self::SUCCESS;
    }
}
