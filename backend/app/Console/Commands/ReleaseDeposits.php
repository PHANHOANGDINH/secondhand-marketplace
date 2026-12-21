<?php

namespace App\Console\Commands;

use App\Services\DepositReleaseService;
use App\Services\Money;
use Illuminate\Console\Command;

/** Lệnh chạy một lần: trả ký quỹ còn lại cho người bán (cộng vào tiền sàn cần chuyển). */
class ReleaseDeposits extends Command
{
    protected $signature = 'deposits:release {--apply : Write the changes; without it the command only lists them}';

    protected $description = 'Give the remaining shop deposits back: add them to the money the platform has to transfer';

    public function handle(DepositReleaseService $deposits): int
    {
        $remaining = DepositReleaseService::remaining();
        foreach ($remaining as $shopId => $balance) {
            $amount = $this->option('apply') ? $deposits->release($shopId) : $balance;
            $this->line("Shop {$shopId}: ".Money::vnd($amount));
        }
        $this->info(count($remaining).($this->option('apply') ? ' deposits released.' : ' deposits to release (run again with --apply).'));

        return self::SUCCESS;
    }
}
