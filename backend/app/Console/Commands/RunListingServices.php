<?php

namespace App\Console\Commands;

use App\Services\ListingBoostService;
use Illuminate\Console\Command;

/** Lệnh định kỳ của dịch vụ tin đăng: dừng/chạy tiếp theo chế tài, đẩy tin đến giờ, kết thúc dịch vụ hết hạn. */
class RunListingServices extends Command
{
    protected $signature = 'services:run {--limit=200 : Maximum bumps in one run}';

    protected $description = 'Bump the listings that are due, pause or resume the services of sanctioned shops, end the ones that are over';

    public function handle(ListingBoostService $boosts): int
    {
        $changed = $boosts->syncShops();
        $expired = $boosts->expire();
        $bumped = $boosts->bumpDue(max(1, min(500, (int) $this->option('limit'))));
        $this->info("Bumped $bumped, expired $expired, paused or resumed $changed.");

        return self::SUCCESS;
    }
}
