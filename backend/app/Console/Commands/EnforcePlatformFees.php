<?php

namespace App\Console\Commands;

use App\Services\PlatformFeeService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: cấn trừ phí sàn, nhắc nợ, áp các bậc quá hạn, cập nhật huy hiệu uy tín. */
class EnforcePlatformFees extends Command
{
    protected $signature = 'fees:enforce {--limit=500 : Maximum shops checked per invocation}';

    protected $description = 'Offset due platform fees, remind shops, apply the overdue steps and refresh the trusted badge';

    public function handle(PlatformFeeService $fees): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 5000.');

            return self::INVALID;
        }
        $result = $fees->enforce(null, $limit);
        $this->info("Platform fees: {$result['offset']} offset, {$result['reminded']} reminded, {$result['blocked']} blocked, {$result['hidden']} hidden, {$result['locked']} suspended, {$result['trusted']} trusted.");

        return self::SUCCESS;
    }
}
