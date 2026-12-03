<?php

namespace App\Console\Commands;

use App\Services\PriceOfferService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: đóng các thương lượng giá quá hạn. */
class ExpirePriceOffers extends Command
{
    protected $signature = 'offers:expire {--limit=500 : Maximum negotiations closed per invocation}';

    protected $description = 'Close price negotiations past their deadline and release the units they held';

    public function handle(PriceOfferService $offers): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 5000.');

            return self::INVALID;
        }
        $this->info('Offers expired: '.$offers->expireDue($limit));

        return self::SUCCESS;
    }
}
