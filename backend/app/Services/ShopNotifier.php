<?php

namespace App\Services;

use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Gửi một thông báo cho chủ gian hàng, không gửi trùng (theo khóa), phát sau khi giao dịch lưu xong. */
class ShopNotifier
{
    public function owner(Shop $shop, string $type, string $key, string $message, string $target): void
    {
        $owner = User::find($shop->owner_id);
        if (! $owner) {
            return;
        }
        $row = $owner->notifications()->firstOrCreate(['dedup_key' => hash('sha256', $key)], ['id' => (string) Str::uuid(), 'type' => $type,
            'data' => ['type' => $type, 'message' => $message, 'target_route' => $target]]);
        if ($row->wasRecentlyCreated) {
            $payload = (new NotificationResource($row))->resolve();
            DB::afterCommit(fn () => event(new NotificationCreated($owner->id, $payload)));
        }
    }
}
