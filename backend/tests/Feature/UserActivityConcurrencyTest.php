<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserActivity;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Hai tiến trình ghi thao tác cùng lúc cho một người dùng: vẫn tối đa 10 bản ghi. */
class UserActivityConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_real_mysql_concurrent_requests_still_keep_at_most_ten_actions(): void
    {
        $user = User::factory()->create();
        $dir = storage_path('framework/testing');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $prefix = $dir.'/activity-'.Str::uuid();
        $go = $prefix.'-go';
        $paths = [$go];
        $processes = [];
        try {
            foreach (['a', 'b'] as $worker) {
                $ready = $prefix.'-'.$worker;
                $paths[] = $ready;
                $job = ['user' => $user->id, 'count' => 8, 'prefix' => $worker, 'ready' => $ready, 'go' => $go];
                $process = new Process([PHP_BINARY, base_path('tests/Support/activity-worker.php'), json_encode($job, JSON_THROW_ON_ERROR)], base_path(),
                    ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'secondhand_marketplace_test', 'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array'], null, 35);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 20;
            while (count(array_filter(array_slice($paths, 1), 'is_file')) !== count($processes)) {
                foreach ($processes as $process) {
                    if (! $process->isRunning()) {
                        $this->fail('Worker exited before barrier: '.$process->getErrorOutput());
                    }
                }
                if (microtime(true) > $deadline) {
                    $this->fail('Workers did not reach barrier');
                }
                usleep(10000);
            }
            file_put_contents($go, 'go');
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
                $this->assertSame(['recorded' => 8], json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR));
            }
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            foreach ($paths as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
        // 16 different actions in total, interleaved: exactly the ten newest are kept.
        $this->assertSame(10, UserActivity::where('user_id', $user->id)->count());
        $this->assertSame(10, UserActivity::where('user_id', $user->id)->distinct()->count('keyword'));
    }
}
