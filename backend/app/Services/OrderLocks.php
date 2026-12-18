<?php

namespace App\Services;

use App\Enums\CategoryStatus;
use App\Enums\ShopStatus;
use App\Enums\UserStatus;
use App\Models\Category;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Khóa dữ liệu theo một thứ tự cố định để tránh deadlock. */
class OrderLocks
{
    /** Khóa các tài khoản theo id tăng dần. */
    public function accounts(array $ids): Collection
    {
        return User::withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /** Chặn tài khoản bị khóa hoặc đã xóa. */
    public function active(User $user): void
    {
        abort_unless(! $user->trashed() && $user->status === UserStatus::ACTIVE, 403);
    }

    /** Khóa và lấy toàn bộ danh mục. */
    public function categories(): Collection
    {
        return Category::orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /** Gian hàng, chủ gian hàng và danh mục có đang cho phép bán không. */
    public function eligible(Shop $shop, User $owner, Collection $categories, int $categoryId): bool
    {
        if ($shop->trashed() || $shop->status !== ShopStatus::ACTIVE || $shop->sanction_hidden_at !== null || $owner->trashed() || $owner->status !== UserStatus::ACTIVE) {
            return false;
        }
        $seen = [];
        while ($categoryId !== 0) {
            $category = $categories->get($categoryId);
            if (! $category || $category->status !== CategoryStatus::ACTIVE || isset($seen[$categoryId]) || count($seen) >= 3) {
                return false;
            }
            $seen[$categoryId] = true;
            $categoryId = $category->parent_id ?? 0;
        }

        return true;
    }

    /**
     * Đơn mới chỉ nhận khi mọi gian hàng trong đơn còn nhận đơn.
     *
     * A shop whose deposit top-up is overdue takes no new order until it tops up (ShopDepositService); its products
     * stay on show. Call with the shop rows locked.
     *
     * @param  iterable<Shop>  $shops
     */
    public function assertTakingOrders(iterable $shops): void
    {
        foreach ($shops as $shop) {
            if ($shop->deposit_cod_blocked_at !== null) {
                abort(response()->json(['message' => 'This shop takes no new orders until its deposit is topped up.', 'code' => 'SHOP_NOT_TAKING_ORDERS', 'shop_id' => (string) $shop->id], 409));
            }
        }
    }

    /**
     * Đơn COD chỉ nhận khi mọi gian hàng trong đơn còn nhận COD.
     *
     * Only a shop left at the former "ZaloPay only" overdue-fee step (lifted by the next fees:enforce run).
     * Call with the shop rows locked.
     *
     * @param  iterable<Shop>  $shops
     */
    public function assertCodAllowed(iterable $shops): void
    {
        foreach ($shops as $shop) {
            if (! $shop->codAvailable()) {
                abort(response()->json(['message' => 'This shop accepts ZaloPay payments only for now.', 'code' => 'COD_UNAVAILABLE', 'shop_id' => (string) $shop->id], 409));
            }
        }
    }

    /** Chạy giao dịch DB, thử lại khi deadlock; vẫn lỗi thì trả 409. */
    public function transaction(callable $callback): mixed
    {
        try {
            return DB::transaction($callback, 3);
        } catch (QueryException $e) {
            if (in_array($e->errorInfo[1] ?? null, [1205, 1213], true) || $e->getCode() === '40001') {
                abort(409, 'Concurrent change. Retry with the same idempotency key or refresh the order.');
            }
            throw $e;
        }
    }
}
