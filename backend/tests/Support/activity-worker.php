<?php

use App\Enums\UserActivityAction;
use App\Models\User;
use App\Services\UserActivityService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Records a run of activities for one user after a shared barrier, in its own PHP process (real MySQL locks).
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::connection()->getDatabaseName() !== 'secondhand_marketplace_test' || DB::selectOne('SELECT DATABASE() name')->name !== 'secondhand_marketplace_test') {
    throw new RuntimeException('Unsafe worker database.');
}
$data = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
file_put_contents($data['ready'], 'ready');
$deadline = microtime(true) + 15;
while (! is_file($data['go'])) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Barrier timeout');
    } usleep(10000);
}
$user = User::findOrFail($data['user']);
$service = app(UserActivityService::class);
for ($i = 0; $i < $data['count']; $i++) {
    $service->record($user, UserActivityAction::SEARCH, keyword: $data['prefix'].' '.$i);
}
echo json_encode(['recorded' => $data['count']]);
