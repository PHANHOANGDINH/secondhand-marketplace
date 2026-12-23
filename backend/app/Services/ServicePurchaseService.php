<?php

namespace App\Services;

use App\Enums\ProductStatus;
use App\Enums\ServicePackageType;
use App\Enums\ShopStatus;
use App\Models\ListingBoost;
use App\Models\Product;
use App\Models\ServicePackage;
use App\Models\ServicePayment;
use App\Models\ServicePurchase;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mua dịch vụ tin đăng qua ZaloPay.
 *
 * The seller picks a listing and a package; the price is the package's price in the database, frozen with its name,
 * days and benefits in the purchase. The service starts only when ZaloPay confirms the money (callback with a valid
 * MAC, or our own query), once per purchase, in one transaction. The transaction reference carries `_DV`.
 * Lock order: account, shop, package, listing, payment, purchase, boost.
 */
class ServicePurchaseService
{
    public function __construct(private ZaloPayGateway $gateway, private ListingBoostService $boosts, private AuditService $audit, private ShopNotifier $notifier, private ServiceRefundService $refunds) {}

    /** Vì sao gian hàng chưa mua được dịch vụ (null: mua được). */
    public static function refusal(Shop $shop): ?string
    {
        if (ListingBoostService::blocked($shop)) {
            return 'Gian hàng đang bị chế tài nên chưa mua được dịch vụ.';
        }

        return $shop->status === ShopStatus::ACTIVE ? null : 'Gian hàng cần đang hoạt động để mua dịch vụ.';
    }

    /**
     * Mở một lượt mua và lấy đường dẫn thanh toán.
     *
     * `$data`: service_package_id, product_id (none for the Pro shop), expected_price (what the seller saw; 409 when
     * it changed). A pending attempt for the same thing, still valid, is given back. The gateway is called after commit.
     */
    public function start(User $user, array $data): ServicePurchase
    {
        $this->gateway->configured();
        $purchase = DB::transaction(function () use ($user, $data): ServicePurchase {
            $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $shop = Shop::where('owner_id', $owner->id)->lockForUpdate()->firstOrFail();
            $refusal = self::refusal($shop);
            abort_if($refusal !== null, 409, (string) $refusal);
            $package = ServicePackage::whereKey($data['service_package_id'])->where('is_active', true)->lockForUpdate()->first();
            abort_if($package === null, 409, 'Gói dịch vụ này không còn bán. Vui lòng tải lại.');
            abort_unless(bccomp($package->price, (string) $data['expected_price'], 2) === 0, 409, 'Giá gói dịch vụ vừa thay đổi. Vui lòng tải lại.');
            $product = $package->type->forListing() ? $this->listing($shop, $data['product_id'] ?? null) : null;
            ZaloPayGateway::amount($package->price);
            $pending = ServicePurchase::where('shop_id', $shop->id)->where('service_package_id', $package->id)->where('product_id', $product?->id)->where('status', ServicePurchase::PENDING)
                ->whereHas('payment', fn ($payment) => $payment->where('status', ServicePayment::PENDING)->whereNotNull('order_url')->where('expires_at', '>', now()->addMinute()->format('Y-m-d H:i:s.u')))
                ->latest('id')->get()->first(fn (ServicePurchase $row): bool => $row->snapshot == $package->snapshot());
            if ($pending) {
                return $pending;
            }
            $payment = ServicePayment::create(['user_id' => $owner->id, 'amount' => $package->price, 'status' => ServicePayment::PENDING,
                // ZaloPay refuses an app_trans_id over 40 characters (-401): yymmdd + "_DV" + 31 hex digits = 40.
                'transaction_reference' => now('Asia/Ho_Chi_Minh')->format('ymd').'_DV'.substr(str_replace('-', '', (string) Str::uuid()), 0, 31),
                'gateway_app_id' => (int) config('zalopay.app_id'), 'gateway_app_time' => now()->getTimestampMs(), 'expires_at' => now()->addSeconds(config('zalopay.expire_seconds'))]);
            $purchase = ServicePurchase::create(['user_id' => $owner->id, 'shop_id' => $shop->id, 'service_package_id' => $package->id, 'product_id' => $product?->id,
                'amount' => $package->price, 'payment_id' => $payment->id, 'status' => ServicePurchase::PENDING, 'snapshot' => $package->snapshot()]);
            $this->audit->record($owner, 'service_purchases', $purchase->id, 'service.ordered', null, ServicePurchase::PENDING, $package->code.' '.$package->price);

            return $purchase;
        }, 3);
        // Claimed once (a parallel request gets the same attempt back); external HTTP never runs in a transaction.
        if (ServicePayment::whereKey($purchase->payment_id)->whereNull('gateway_requested_at')->update(['gateway_requested_at' => now()]) === 0) {
            return $purchase->refresh()->load('payment');
        }
        $result = $this->gateway->createService($purchase->payment, $purchase);
        if (($result['return_code'] ?? null) !== 1 || ! ZaloPayGateway::safeUrl($result['order_url'] ?? null)) {
            $this->fail($purchase);
            abort(502, 'Chưa mở được trang thanh toán ZaloPay. Vui lòng thử lại.');
        }
        // Only while still pending: the callback may already have been here.
        ServicePayment::whereKey($purchase->payment_id)->where('status', ServicePayment::PENDING)->update(['order_url' => $result['order_url']]);

        return $purchase->refresh()->load('payment');
    }

    /** Tin được mua dịch vụ: của gian hàng này và đang hiển thị trên sàn. */
    private function listing(Shop $shop, mixed $id): Product
    {
        $product = $id === null ? null : Product::where('shop_id', $shop->id)->whereKey($id)->lockForUpdate()->first();
        abort_if($product === null, 422, 'Hãy chọn một tin đăng của gian hàng.');
        abort_unless(app(ProductQuery::class)->publicVisible()->whereKey($product->id)->exists(), 409, 'Tin này chưa hiển thị trên sàn nên chưa mua được dịch vụ.');

        return $product;
    }

    /** Lượt mua không trả tiền: hết hạn hoặc ZaloPay từ chối. */
    private function fail(ServicePurchase $purchase): void
    {
        DB::transaction(function () use ($purchase): void {
            $payment = ServicePayment::whereKey($purchase->payment_id)->lockForUpdate()->firstOrFail();
            if ($payment->status !== ServicePayment::PENDING) {
                return;
            }
            $payment->forceFill(['status' => ServicePayment::FAILED, 'order_url' => null])->save();
            ServicePurchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail()->forceFill(['status' => ServicePurchase::FAILED])->save();
            $this->audit->record(null, 'service_purchases', $purchase->id, 'service.payment_failed', ServicePurchase::PENDING, ServicePurchase::FAILED, $payment->transaction_reference);
        }, 3);
    }

    /** Kết quả ZaloPay gửi về (đã kiểm chữ ký): 1 nhận, 2 đã ghi trước đó, -1 từ chối. */
    public function callback(array $data): int
    {
        $payment = ServicePayment::where('transaction_reference', $data['app_trans_id'] ?? '')->first();
        if (! $payment || (string) ($data['app_id'] ?? '') !== (string) $payment->gateway_app_id || ($data['app_user'] ?? '') !== 'seller-'.$payment->user_id || (string) ($data['app_time'] ?? '') !== (string) $payment->gateway_app_time) {
            return -1;
        }

        return $this->confirm($payment, $data);
    }

    /** Chủ động hỏi ZaloPay: người bán vừa quay lại, hoặc lệnh đối soát định kỳ. */
    public function sync(ServicePurchase $purchase): ServicePurchase
    {
        $payment = $purchase->payment;
        // Never sent to ZaloPay and past its 15 minutes: nobody can pay it any more.
        if ($payment->status === ServicePayment::PENDING && $payment->gateway_requested_at === null && $payment->expires_at->isPast()) {
            $this->fail($purchase);

            return $purchase->refresh()->load('payment');
        }
        if ($payment->status === ServicePayment::PAID || $payment->gateway_requested_at === null) {
            return $purchase;
        }
        $result = $this->gateway->query($payment);
        if (($result['return_code'] ?? null) === 1) {
            $this->confirm($payment, $result);
        } elseif (($result['return_code'] ?? null) === 2 && ($result['is_processing'] ?? true) === false && $payment->expires_at->copy()->addMinute()->isPast()) {
            $this->fail($purchase);
        }

        return $purchase->refresh()->load('payment');
    }

    /**
     * Ghi nhận tiền đã về và bật dịch vụ (một lần cho mỗi lượt mua).
     *
     * Money that arrives gives the service, even after the attempt expired; for a shop sanctioned meanwhile it starts
     * paused. When the service can no longer be given (the listing was taken down or deleted, the shop is gone), the
     * platform refunds it instead (ServiceRefundService, sent by services:run).
     */
    private function confirm(ServicePayment $payment, array $data): int
    {
        $amount = $data['amount'] ?? null;
        $transaction = $data['zp_trans_id'] ?? null;
        if ((! is_int($amount) && ! is_string($amount)) || ! preg_match('/^[0-9]+$/D', (string) $amount) || bccomp((string) $amount, $payment->amount, 2) !== 0
            || (! is_string($transaction) && ! is_int($transaction)) || ! preg_match('/^[1-9][0-9]{0,99}$/D', (string) $transaction)
            || (isset($data['app_trans_id']) && $data['app_trans_id'] !== $payment->transaction_reference)) {
            return -1;
        }
        try {
            return DB::transaction(function () use ($payment, $transaction): int {
                $owner = User::withTrashed()->whereKey($payment->user_id)->lockForUpdate()->firstOrFail();
                $shop = Shop::withTrashed()->whereKey($payment->purchase()->value('shop_id'))->lockForUpdate()->firstOrFail();
                $locked = ServicePayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if ($locked->gateway_transaction_id !== null) {
                    return hash_equals($locked->gateway_transaction_id, (string) $transaction) ? 2 : -1;
                }
                $purchase = ServicePurchase::where('payment_id', $locked->id)->lockForUpdate()->firstOrFail();
                $from = $purchase->status;
                $locked->forceFill(['status' => ServicePayment::PAID, 'paid_at' => now(), 'gateway_transaction_id' => (string) $transaction, 'order_url' => null])->save();
                $purchase->forceFill(['status' => ServicePurchase::PAID])->save();
                $this->audit->record($owner, 'service_purchases', $purchase->id, 'service.paid', $from, ServicePurchase::PAID, $locked->transaction_reference.' '.$locked->amount);
                $missing = $this->missing($purchase, $shop);
                if ($missing !== null) {
                    $this->refunds->paidButNotGiven($purchase, $locked, 'Đã nhận tiền nhưng không bật được dịch vụ: '.$missing);
                    $this->notifier->owner($shop, 'SERVICE_REFUND_STARTED', 'service-refund-started|'.$purchase->id,
                        'Đã nhận '.Money::vnd($purchase->amount).' nhưng không bật được dịch vụ "'.$purchase->snapshot['name'].'": '.$missing.' Sàn sẽ hoàn lại số tiền này.', '/seller/services');

                    return 1;
                }
                if (ServicePackageType::from($purchase->snapshot['type'])->isAuctionCredit()) {
                    $credit = app(AuctionCreditService::class)->grant($purchase);
                    $this->audit->record($owner, 'auction_credits', $credit->id, 'auction_credit.granted', null, $credit->kind, 'purchase '.$purchase->id);
                    $this->notifier->owner($shop, 'SERVICE_ACTIVATED', 'service-activated|'.$purchase->id, 'Đã thêm 1 lượt mở phiên đấu giá, dùng đến '
                        .$credit->expires_at->copy()->setTimezone(SellerReportRange::TIMEZONE)->format('H:i d/m/Y').'.', '/seller/auctions');

                    return 1;
                }
                $boost = $this->boosts->activate($purchase, $shop);
                $this->notifier->owner($shop, 'SERVICE_ACTIVATED', 'service-activated|'.$purchase->id, $this->activated($purchase, $boost), '/seller/services');

                return 1;
            }, 3);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                return -1;
            }
            throw $exception;
        }
    }

    /** Vì sao không bật được dịch vụ của lượt mua đã trả tiền (null: bật được). */
    private function missing(ServicePurchase $purchase, Shop $shop): ?string
    {
        if ($shop->trashed()) {
            return 'gian hàng đã đóng.';
        }
        $product = $purchase->product_id ? Product::withTrashed()->whereKey($purchase->product_id)->lockForUpdate()->first() : null;

        return match (true) {
            $purchase->product_id !== null && ($product === null || $product->trashed()) => 'tin đã bị xóa.',
            $product?->status === ProductStatus::REJECTED => 'tin đã bị quản trị viên gỡ.',
            default => null,
        };
    }

    private function activated(ServicePurchase $purchase, ListingBoost $boost): string
    {
        $name = $purchase->snapshot['name'];
        $what = $boost->type === ServicePackageType::PRO_SHOP ? 'cho gian hàng' : 'cho tin "'.$purchase->product->name.'"';
        $when = match (true) {
            $boost->status === ListingBoost::PAUSED => 'sẽ chạy khi hết chế tài',
            $boost->starts_at->isFuture() => 'sẽ chạy từ '.$boost->starts_at->copy()->setTimezone(SellerReportRange::TIMEZONE)->format('H:i d/m/Y'),
            default => 'đã bắt đầu',
        };

        return 'Đã nhận '.Money::vnd($purchase->amount).". Dịch vụ \"{$name}\" {$what} {$when}.";
    }
}
