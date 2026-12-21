<?php

namespace App\Console\Commands;

use App\Services\SellerPayoutService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: chốt sổ các đơn đã qua hạn trả hàng (tiền sàn phải chuyển cho gian hàng). */
class SettleLedger extends Command
{
    protected $signature = 'ledger:settle {--limit=200 : Maximum shop orders settled per invocation}';

    protected $description = 'Book what the platform owes each shop for completed orders whose return window has passed';

    public function handle(SellerPayoutService $payouts): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 1000.');

            return self::INVALID;
        }
        $this->info('Shop orders settled: '.$payouts->settleDue($limit));

        return self::SUCCESS;
    }
}
