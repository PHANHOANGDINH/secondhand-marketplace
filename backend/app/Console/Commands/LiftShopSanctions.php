<?php

namespace App\Console\Commands;

use App\Services\ShopSanctionService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: gỡ các chế tài gian hàng đã hết thời hạn. */
class LiftShopSanctions extends Command
{
    protected $signature = 'sanctions:lift {--limit=500 : Maximum sanctions lifted per invocation}';

    protected $description = 'Lift shop sanctions whose time has ended (demotion, badge removal, hiding)';

    public function handle(ShopSanctionService $sanctions): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 5000.');

            return self::INVALID;
        }
        $this->info('Shop sanctions lifted: '.$sanctions->liftExpired($limit).'.');

        return self::SUCCESS;
    }
}
