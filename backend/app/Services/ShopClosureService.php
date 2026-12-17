<?php

namespace App\Services;

use App\Enums\AuctionStatus;
use App\Enums\ProductStatus;
use App\Enums\ReturnStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Enums\UserStatus;
use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Người bán đóng hoặc mở lại gian hàng.
 *
 * Closing needs nothing left to finish: no order part still open, no return still open, no auction scheduled, live
 * or waiting for its winner to check out. The shop and its listings leave the public pages (listings go to HIDDEN,
 * for the seller to publish again later). The deposit is held for the hold days, then the fee still owed is offset
 * and the rest refunded (ShopDepositService). Reopening needs every fee paid and, for an official shop, the deposit
 * back at the minimum. Lock order: account, shop, products.
 */
class ShopClosureService
{
    private const OPEN_RETURNS = [ReturnStatus::REQUESTED, ReturnStatus::APPROVED, ReturnStatus::DISPUTED, ReturnStatus::RETURN_SHIPPING, ReturnStatus::RECEIVED];

    public function __construct(private AuditService $audit) {}

    /**
     * Những việc còn dở khiến gian hàng chưa đóng được.
     *
     * @return array{orders: int, returns: int, auctions: int}
     */
    public static function unfinished(Shop $shop): array
    {
        $orders = DB::table('shop_orders')->where('shop_id', $shop->id)->whereNotIn('status', [ShopOrderStatus::COMPLETED->value, ShopOrderStatus::CANCELLED->value])->count();
        $returns = DB::table('return_requests')->join('order_items', 'order_items.id', '=', 'return_requests.order_item_id')->join('shop_orders', 'shop_orders.id', '=', 'order_items.shop_order_id')
            ->where('shop_orders.shop_id', $shop->id)->whereIn('return_requests.status', array_map(fn (ReturnStatus $status): string => $status->value, self::OPEN_RETURNS))->count();
        $auctions = DB::table('auctions')->join('products', 'products.id', '=', 'auctions.product_id')->where('products.shop_id', $shop->id)
            ->where(fn ($query) => $query->whereIn('auctions.status', [AuctionStatus::SCHEDULED->value, AuctionStatus::LIVE->value])
                ->orWhere(fn ($query) => $query->where('auctions.status', AuctionStatus::ENDED->value)->whereNull('auctions.winner_order_id')->where('auctions.winner_checkout_expires_at', '>', now()->format('Y-m-d H:i:s.u'))))->count();

        return ['orders' => $orders, 'returns' => $returns, 'auctions' => $auctions];
    }

    /** Người bán đóng gian hàng của mình. */
    public function close(User $user, array $data): Shop
    {
        return DB::transaction(function () use ($user, $data): Shop {
            $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $shop = Shop::where('owner_id', $owner->id)->lockForUpdate()->firstOrFail();
            abort_unless($shop->status->value === $data['expected_status'] && $shop->status === ShopStatus::ACTIVE, 409, 'Shop status has changed. Reload and try again.');
            $left = self::unfinished($shop);
            if (array_sum($left) > 0) {
                abort(response()->json(['message' => 'Finish the open orders, returns and auctions before closing the shop.', 'code' => 'SHOP_HAS_OPEN_WORK', 'unfinished' => $left], 409));
            }
            $hidden = Product::where('shop_id', $shop->id)->where('status', ProductStatus::ACTIVE)->orderBy('id')->lockForUpdate()->pluck('id');
            Product::whereIn('id', $hidden)->update(['status' => ProductStatus::HIDDEN]);
            $hold = max(0, (int) config('marketplace.shop_deposit_refund_hold_days'));
            $shop->forceFill(['status' => ShopStatus::CLOSED, 'closed_at' => now(), 'deposit_refund_due_at' => now()->addDays($hold), 'deposit_due_at' => null, 'trusted_at' => null])->save();
            $reason = trim($data['reason']);
            $this->audit->record($owner, 'shops', $shop->id, 'shop.closed', ShopStatus::ACTIVE->value, ShopStatus::CLOSED->value, mb_substr($reason, 0, 900).' (ẩn '.$hidden->count().' tin)');
            $deposit = ShopDepositService::balance($shop->id);
            $this->notify($owner, 'SHOP_CLOSED', 'shop-closed|'.$shop->id.'|'.$shop->closed_at->format('Y-m-d H:i:s.u'), "Gian hàng \"{$shop->name}\" đã đóng.".(bccomp($deposit, '0', 2) > 0
                ? ' Ký quỹ '.PlatformFeeService::money($deposit).' được giữ '.$hold.' ngày, sau đó sàn hoàn lại phần còn lại sau khi trừ phí còn nợ.'
                : ''));

            return $shop;
        }, 3);
    }

    /** Người bán mở lại gian hàng đã đóng. */
    public function reopen(User $user, array $data): Shop
    {
        return DB::transaction(function () use ($user, $data): Shop {
            $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $shop = Shop::where('owner_id', $owner->id)->lockForUpdate()->firstOrFail();
            abort_unless($shop->status->value === $data['expected_status'] && $shop->status === ShopStatus::CLOSED, 409, 'Shop status has changed. Reload and try again.');
            abort_unless($owner->status === UserStatus::ACTIVE, 403);
            $owed = CommissionService::position($shop->id)['fee'];
            if (bccomp($owed, '0', 2) > 0) {
                abort(response()->json(['message' => 'Pay the platform fee still owed before reopening.', 'code' => 'FEE_DEBT', 'fee_owed' => $owed], 409));
            }
            $missing = ShopDepositService::shortfall($shop);
            if (bccomp($missing, '0', 2) > 0) {
                abort(response()->json(['message' => 'Pay the deposit again before reopening.', 'code' => 'DEPOSIT_REQUIRED', 'deposit_missing' => $missing], 409));
            }
            $shop->forceFill(['status' => ShopStatus::ACTIVE, 'closed_at' => null, 'deposit_refund_due_at' => null])->save();
            $this->audit->record($owner, 'shops', $shop->id, 'shop.reopened', ShopStatus::CLOSED->value, ShopStatus::ACTIVE->value, 'Đã trả hết phí sàn'.($shop->official_at ? ' và nộp đủ ký quỹ.' : '.'));
            $this->notify($owner, 'SHOP_REOPENED', 'shop-reopened|'.$shop->id.'|'.now()->format('Y-m-d H:i:s.u'), "Gian hàng \"{$shop->name}\" đã mở lại. Các tin đã ẩn khi đóng gian hàng có thể đăng lại ở trang Tin của tôi.");

            return $shop;
        }, 3);
    }

    /** Một thông báo (không trùng), phát sau khi giao dịch lưu xong. */
    private function notify(User $user, string $type, string $key, string $message): void
    {
        $row = $user->notifications()->firstOrCreate(['dedup_key' => hash('sha256', $key)], ['id' => (string) Str::uuid(), 'type' => $type, 'data' => ['type' => $type, 'message' => $message, 'target_route' => '/seller/finance']]);
        if ($row->wasRecentlyCreated) {
            $payload = (new NotificationResource($row))->resolve();
            DB::afterCommit(fn () => event(new NotificationCreated($user->id, $payload)));
        }
    }
}
