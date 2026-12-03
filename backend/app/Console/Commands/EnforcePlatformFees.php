<?php

namespace App\Console\Commands;

use App\Services\PlatformFeeService;
use Illuminate\Console\Command;

/** Lệnh định kỳ: nhắc phí sàn và khóa gian hàng quá hạn. */
class EnforcePlatformFees extends Command
{
    protected $signature = 'fees:enforce {--limit=500 : Maximum shops checked per invocation}';

    protected $description = 'Remind shops of the platform fee due on the due day and suspend shops with an overdue fee';

    public function handle(PlatformFeeService $fees): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 5000.');

            return self::INVALID;
        }
        $result = $fees->enforce(null, $limit);
        $this->info("Platform fees: {$result['reminded']} reminded, {$result['locked']} suspended.");

        return self::SUCCESS;
    }
}
