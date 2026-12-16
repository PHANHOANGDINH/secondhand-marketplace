<?php

namespace App\Console\Commands;

use App\Services\AssistantNudgeService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: Passi nhắc giỏ hàng bỏ quên quá 24 giờ. */
class NudgeAbandonedCarts extends Command
{
    protected $signature = 'assistant:nudge-carts {--limit=200 : Maximum carts checked per invocation}';

    protected $description = 'Send a Passi nudge to users whose cart has not changed for a day';

    public function handle(AssistantNudgeService $nudges): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 5000.');

            return self::INVALID;
        }
        $this->info('Forgotten carts: '.$nudges->abandonedCarts($limit).' nudged.');

        return self::SUCCESS;
    }
}
