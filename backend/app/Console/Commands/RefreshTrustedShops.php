<?php

namespace App\Console\Commands;

use App\Services\TrustedShopService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: xét lại huy hiệu "Gian hàng uy tín". */
class RefreshTrustedShops extends Command
{
    protected $signature = 'shops:refresh-trust';

    protected $description = 'Give or take the trusted-shop badge by completed orders, reviews, age and sanctions';

    public function handle(TrustedShopService $trust): int
    {
        $this->info('Trusted shops: '.$trust->refresh());

        return self::SUCCESS;
    }
}
