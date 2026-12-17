<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\FeePaymentClaim;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Report;
use App\Models\ReturnRequest;
use App\Models\Shop;
use App\Models\ShopAppeal;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Gửi thông báo cho mọi quản trị viên khi có việc mới.
 *
 * Tells every active administrator that new work is waiting: a report, a listing to review, a shop appeal,
 * a disputed return, a payment to reconcile or a platform fee paid by transfer. Called inside the caller's
 * transaction, so the rows commit (or roll back) with the work itself; the broadcast is sent after commit.
 * One row per admin and event.
 */
class AdminNotificationService
{
    /** Báo có báo cáo vi phạm mới. */
    public function reported(Report $report): void
    {
        $this->send('ADMIN_REPORT', 'report:'.$report->id, "Báo cáo vi phạm mới: {$report->target_type->label()} \"{$report->target_name}\".", '/admin/reports?report='.$report->id);
    }

    /**
     * Báo có tin đăng cần duyệt (người bán xin mở lại, hoặc bị ẩn vì nhiều báo cáo).
     *
     * `$why`: "reopen" (the seller asks to put it back on sale) or "reported" (hidden after several reports).
     */
    public function productToReview(Product $product, string $why): void
    {
        $message = $why === 'reopen'
            ? "Người bán xin mở lại tin \"{$product->name}\", cần duyệt."
            : "Tin \"{$product->name}\" đã tự ẩn vì nhiều người báo cáo, cần xem xét.";
        $this->send('ADMIN_PRODUCT_REVIEW', 'product:'.$product->id.':'.$why.':'.$product->updated_at?->toISOString(), $message, '/admin/products?inspect='.$product->id);
    }

    /** Báo có gian hàng gửi kháng nghị. */
    public function shopAppeal(ShopAppeal $appeal, Shop $shop): void
    {
        $this->send('ADMIN_SHOP_APPEAL', 'appeal:'.$appeal->id, "Gian hàng \"{$shop->name}\" gửi kháng nghị xin mở lại.", '/admin/shop-appeals');
    }

    /** Báo có yêu cầu trả hàng bị khiếu nại. */
    public function returnDisputed(ReturnRequest $return): void
    {
        $this->send('ADMIN_RETURN_DISPUTE', 'return:'.$return->id.':dispute', "Yêu cầu trả hàng #{$return->id} bị khiếu nại, cần quản trị viên quyết định.", '/admin/returns');
    }

    /** Báo có thanh toán ZaloPay cần đối soát thủ công. */
    public function paymentToReconcile(Payment $payment, string $orderCode): void
    {
        $this->send('ADMIN_PAYMENT_RECONCILE', 'payment:'.$payment->id.':reconcile', "Thanh toán ZaloPay của đơn {$orderCode} cần đối soát thủ công.", '/admin/orders?order='.$payment->order_id);
    }

    /** Báo có ký quỹ của gian hàng đã đóng cần hoàn thủ công. */
    public function depositRefund(Shop $shop, string $amount): void
    {
        $this->send('ADMIN_DEPOSIT_REFUND', 'deposit-refund:'.$shop->id.':'.$shop->closed_at?->format('YmdHisu'), "Gian hàng \"{$shop->name}\" đã đóng, cần hoàn ".PlatformFeeService::money($amount).' ký quỹ cho người bán.', '/admin/finance?deposits=1');
    }

    /** Báo người bán đã chuyển khoản phí sàn, cần đối chiếu. */
    public function feeClaim(FeePaymentClaim $claim, Shop $shop, string $amount): void
    {
        $this->send('ADMIN_FEE_CLAIM', 'fee-claim:'.$claim->id, "Gian hàng \"{$shop->name}\" báo đã chuyển khoản {$amount} phí sàn, cần đối chiếu.", '/admin/finance?claims=1');
    }

    /** Ghi một thông báo cho từng quản trị viên, không gửi trùng. */
    private function send(string $type, string $eventKey, string $message, string $target): void
    {
        $admins = User::where('role', UserRole::ADMIN)->where('status', UserStatus::ACTIVE)->orderBy('id')->get();
        foreach ($admins as $admin) {
            $data = ['type' => $type, 'message' => $message, 'target_route' => $target];
            $row = $admin->notifications()->firstOrCreate(['dedup_key' => hash('sha256', $admin->id.'|'.$type.'|'.$eventKey)], ['id' => (string) Str::uuid(), 'type' => $type, 'data' => $data]);
            if ($row->wasRecentlyCreated) {
                event(new NotificationCreated($admin->id, (new NotificationResource($row))->resolve()));
            }
        }
    }
}
