<?php

namespace App\Console\Commands;

use App\Services\PlatformFeeService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: hạng gian hàng, cấn trừ phí sàn, nhắc nợ, bậc quá hạn, ký quỹ, huy hiệu uy tín. */
class EnforcePlatformFees extends Command
{
    protected $signature = 'fees:enforce {--limit=500 : Maximum shops checked per invocation}';

    protected $description = 'Make shops official, offset due fees, remind shops, apply the overdue steps, enforce deposits and refresh the trusted badge';

    public function handle(PlatformFeeService $fees): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 5000.');

            return self::INVALID;
        }
        $result = $fees->enforce(null, $limit);
        $this->info("Platform fees: {$result['released']} released, {$result['official']} official, {$result['offset']} offset, {$result['reminded']} reminded, {$result['demoted']} demoted, {$result['zalopay_only']} ZaloPay only, {$result['deposit_blocked']} deposit overdue, {$result['refunds_due']} refunds due, {$result['trusted']} trusted.");

        return self::SUCCESS;
    }
}
