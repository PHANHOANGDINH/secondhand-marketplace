<?php

namespace App\Console\Commands;

use App\Services\VoucherMissionService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: tặng voucher cho người hoàn thành nhiệm vụ. */
class AwardVoucherMissions extends Command
{
    protected $signature = 'vouchers:award-missions {--limit=200 : Maximum vouchers given per invocation}';

    protected $description = 'Give mission vouchers for completed orders whose return window has passed';

    public function handle(VoucherMissionService $missions): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 1000.');

            return self::INVALID;
        }
        $this->info('Vouchers given: '.$missions->awardDue($limit));

        return self::SUCCESS;
    }
}
