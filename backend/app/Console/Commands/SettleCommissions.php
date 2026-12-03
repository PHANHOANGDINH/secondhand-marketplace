<?php

namespace App\Console\Commands;

use App\Services\CommissionService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: chốt hoa hồng các đơn đã qua hạn trả hàng. */
class SettleCommissions extends Command
{
    protected $signature = 'ledger:settle {--limit=200 : Maximum shop orders settled per invocation}';

    protected $description = 'Settle platform commission for completed orders whose return window has passed';

    public function handle(CommissionService $commission): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 1000.');

            return self::INVALID;
        }
        $this->info('Shop orders settled: '.$commission->settleDue($limit));

        return self::SUCCESS;
    }
}
