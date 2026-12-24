<?php

namespace App\Services;

use App\Enums\UserActivityAction;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Models\UserActivity;
use Illuminate\Support\Facades\DB;

/**
 * Lưu 10 thao tác gần nhất của người dùng.
 *
 * Records each action at once (signed-in users only). With the user row locked: the same action as the one just
 * before (same target or keyword) only refreshes its time; otherwise a new row is added and every row beyond the
 * ten newest of that user is removed, so a user never has more than ten, even with requests at the same time.
 */
class UserActivityService
{
    public const LIMIT = 10;

    /** Ghi một thao tác. */
    public function record(?User $user, UserActivityAction $action, ?int $targetId = null, ?string $keyword = null): void
    {
        $keyword = $keyword === null ? null : mb_substr(preg_replace('/\s+/u', ' ', trim($keyword)), 0, 100);
        if (! $user || ($action === UserActivityAction::SEARCH ? $keyword === '' || $keyword === null : $targetId === null)) {
            return;
        }
        $keyword = $action === UserActivityAction::SEARCH ? $keyword : null;
        DB::transaction(function () use ($user, $action, $targetId, $keyword): void {
            // first(), not exists(): TiDB does not take the row lock inside an EXISTS subquery (error 9007 under concurrency).
            if (! User::whereKey($user->id)->lockForUpdate()->first()) {
                return;
            }
            $newest = fn () => UserActivity::where('user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id');
            $last = $newest()->first();
            if ($last && $last->action === $action && $last->target_id === $targetId && $last->keyword === $keyword) {
                $last->touch();

                return;
            }
            UserActivity::create(['user_id' => $user->id, 'action' => $action, 'target_id' => $targetId, 'keyword' => $keyword]);
            UserActivity::where('user_id', $user->id)->whereNotIn('id', $newest()->limit(self::LIMIT)->pluck('id'))->delete();
        }, 3);
    }

    /** Xem sản phẩm (không tính sản phẩm của chính mình). */
    public function viewedProduct(?User $user, Product $product): void
    {
        if ($user && (int) Shop::withTrashed()->whereKey($product->shop_id)->value('owner_id') !== (int) $user->id) {
            $this->record($user, UserActivityAction::VIEW_PRODUCT, $product->id);
        }
    }

    /** Xem gian hàng (không tính gian hàng của chính mình). */
    public function viewedShop(?User $user, Shop $shop): void
    {
        if ($user && (int) $shop->owner_id !== (int) $user->id) {
            $this->record($user, UserActivityAction::VIEW_SHOP, $shop->id);
        }
    }
}
