<?php

namespace App\Services;

use App\Enums\ServicePackageType;
use App\Models\AuctionCredit;
use App\Models\ListingBoost;
use App\Models\Product;
use App\Models\ServicePayment;
use App\Models\ServicePurchase;
use App\Models\ServiceRefund;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Hoàn tiền dịch vụ tin đăng.
 *
 * Only a paid service that has not started is refunded: automatically when the money came but the service could not
 * be given (the listing was taken down or deleted, the shop is gone), or when an administrator takes the listing down
 * before its service starts; otherwise by an administrator, with a reason. The service is stopped at once. Money that
 * went through ZaloPay goes back through ZaloPay's refund API (outside any transaction, the m_refund_id kept for a
 * retry, so it is never refunded twice); otherwise an administrator pays it back by hand and records it. The purchase
 * becomes REFUNDED when the refund is done; the seller is told after the commit.
 * Lock order: account, shop, product, payment, purchase, boost, auction credit, refund.
 */
class ServiceRefundService
{
    /** Một lượt gửi ZaloPay chưa có kết quả được coi là đang chạy trong khoảng này. */
    private const IN_FLIGHT_MINUTES = 2;

    /** Số lần tự gửi lại một yêu cầu hoàn tiền ZaloPay chưa thành. */
    private const MAX_ATTEMPTS = 5;

    public function __construct(private ZaloPayGateway $gateway, private AuditService $audit, private ShopNotifier $notifier) {}

    /** Vì sao lượt mua này không hoàn được (null: hoàn được). */
    public static function refusal(ServicePurchase $purchase, ?ListingBoost $boost, ?ServiceRefund $refund, ?AuctionCredit $credit = null): ?string
    {
        return match (true) {
            $purchase->status === ServicePurchase::REFUNDED => 'Lượt mua này đã được hoàn tiền.',
            $purchase->status !== ServicePurchase::PAID => 'Chỉ hoàn tiền lượt mua đã thanh toán.',
            // A refund already under way stopped the service before it started.
            $refund === null && $boost !== null && $boost->started() => 'Dịch vụ đã chạy nên không hoàn tiền.',
            $refund === null && $credit !== null && $credit->spent() => 'Lượt mở phiên đã được dùng hoặc đã hết hạn nên không hoàn tiền.',
            default => null,
        };
    }

    /**
     * Quản trị viên hoàn tiền một lượt mua.
     *
     * `$data`: expected_status (the status the administrator saw, 409 otherwise), reason, manual (the money was paid
     * back outside ZaloPay). A purchase already refunded is given back as it is: repeating the request refunds nothing.
     */
    public function refund(User $admin, ServicePurchase $purchase, array $data): ServiceRefund
    {
        $manual = (bool) ($data['manual'] ?? false);
        $refund = DB::transaction(function () use ($admin, $purchase, $data, $manual): ServiceRefund {
            Shop::withTrashed()->whereKey($purchase->shop_id)->lockForUpdate()->firstOrFail();
            [$payment, $locked, $boost, $refund, $credit] = $this->lock($purchase);
            if ($locked->status === ServicePurchase::REFUNDED && $refund !== null) {
                return $refund;
            }
            abort_unless($locked->status === $data['expected_status'], 409, 'Trạng thái lượt mua vừa thay đổi. Vui lòng tải lại.');
            $refusal = self::refusal($locked, $boost, $refund, $credit);
            abort_if($refusal !== null, 409, (string) $refusal);
            // Never by hand while ZaloPay may still be refunding: the money would go back twice.
            abort_if($refund?->status === ServiceRefund::PENDING && $refund->method === ServiceRefund::ZALOPAY && $refund->updated_at->gt(now()->subMinutes(self::IN_FLIGHT_MINUTES)),
                409, 'Đang chờ ZaloPay trả lời yêu cầu hoàn tiền. Vui lòng thử lại sau ít phút.');
            abort_if(! $manual && ! $this->gateway->canRefund($payment), 422, 'Lượt này không hoàn được qua ZaloPay. Hãy chuyển tiền cho người bán rồi chọn "Đã hoàn thủ công".');

            return $this->open($locked, $payment, $boost, $refund, $admin, $data['reason'], $manual, $credit);
        }, 3);

        return $refund->status !== ServiceRefund::DONE && $refund->method === ServiceRefund::ZALOPAY ? $this->send($refund) : $refund;
    }

    /**
     * Sàn tự hoàn: tiền đã về nhưng không bật được dịch vụ.
     *
     * Inside the caller's transaction, with the payment and the purchase locked. Sent by the scheduler (services:run).
     */
    public function paidButNotGiven(ServicePurchase $purchase, ServicePayment $payment, string $reason): ServiceRefund
    {
        return $this->open($purchase, $payment, null, null, null, $reason, false);
    }

    /**
     * Quản trị viên gỡ tin: hoàn tiền các dịch vụ của tin chưa bắt đầu.
     *
     * Inside the caller's transaction, with the listing locked. A service already running keeps what is left (the
     * listing may be put back), as before.
     *
     * @return int how many refunds were opened
     */
    public function forRemovedListing(Product $product): int
    {
        $ids = ListingBoost::where('product_id', $product->id)->whereIn('status', [ListingBoost::ACTIVE, ListingBoost::PAUSED])->orderBy('id')->pluck('service_purchase_id');
        $opened = 0;
        foreach ($ids as $id) {
            [$payment, $purchase, $boost, $refund] = $this->lock(ServicePurchase::findOrFail($id));
            if (self::refusal($purchase, $boost, $refund) === null && $refund === null) {
                $this->open($purchase, $payment, $boost, null, null, 'Tin bị quản trị viên gỡ trước khi dịch vụ bắt đầu.', false);
                $opened++;
            }
        }

        return $opened;
    }

    /** Khóa lượt trả tiền, lượt mua, dịch vụ và lần hoàn tiền (nếu có), theo thứ tự khóa. */
    private function lock(ServicePurchase $purchase): array
    {
        $payment = ServicePayment::whereKey($purchase->payment_id)->lockForUpdate()->firstOrFail();
        $locked = ServicePurchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
        $boost = ListingBoost::where('service_purchase_id', $locked->id)->lockForUpdate()->first();
        $credit = AuctionCredit::where('service_purchase_id', $locked->id)->lockForUpdate()->first();
        $refund = ServiceRefund::where('service_purchase_id', $locked->id)->lockForUpdate()->first();

        return [$payment, $locked, $boost, $refund, $credit];
    }

    /** Mở (hoặc mở lại) lần hoàn tiền và dừng dịch vụ chưa chạy. Tiền trả tay được ghi nhận xong ngay. */
    private function open(ServicePurchase $purchase, ServicePayment $payment, ?ListingBoost $boost, ?ServiceRefund $refund, ?User $actor, string $reason, bool $manual, ?AuctionCredit $credit = null): ServiceRefund
    {
        $method = ! $manual && $this->gateway->canRefund($payment) ? ServiceRefund::ZALOPAY : ServiceRefund::MANUAL;
        if ($refund === null) {
            $refund = ServiceRefund::create(['service_purchase_id' => $purchase->id, 'amount' => $purchase->amount, 'reason' => mb_substr($reason, 0, 500), 'method' => $method,
                'status' => ServiceRefund::PENDING, 'requested_by' => $actor?->id]);
        } else {
            $refund->forceFill(['method' => $method, 'status' => ServiceRefund::PENDING, 'reason' => mb_substr($reason, 0, 500), 'requested_by' => $actor?->id ?? $refund->requested_by])->save();
        }
        $this->audit->record($actor, 'service_purchases', $purchase->id, 'service.refund_requested', $purchase->status, $purchase->status, $method.' '.$purchase->amount.' '.$reason);
        if ($boost !== null && $boost->status !== ListingBoost::EXPIRED) {
            $this->stop($boost, $actor);
        }
        if ($credit !== null) {
            app(AuctionCreditService::class)->revoke($actor, $credit);
        }
        if ($manual) {
            $this->complete($refund, $purchase, $actor);
        }

        return $refund;
    }

    /**
     * Dừng một dịch vụ chưa bắt đầu.
     *
     * Ends it now with nothing used; the same service queued after it moves forward by its length.
     */
    private function stop(ListingBoost $boost, ?User $actor): void
    {
        $now = now();
        $from = $boost->status;
        if ($boost->type === ServicePackageType::BUMP) {
            $boost->forceFill(['status' => ListingBoost::EXPIRED, 'paused_at' => null, 'remaining_bumps' => 0, 'next_bump_at' => null, 'ends_at' => $now])->save();
        } else {
            $length = (int) $boost->starts_at->diffInMicroseconds($boost->ends_at);
            $later = ListingBoost::where('shop_id', $boost->shop_id)->where('type', $boost->type)->where('product_id', $boost->product_id)->whereKeyNot($boost->id)
                ->whereIn('status', [ListingBoost::ACTIVE, ListingBoost::PAUSED])->where('starts_at', '>=', $boost->ends_at->format('Y-m-d H:i:s.u'))->orderBy('id')->lockForUpdate()->get();
            foreach ($later as $row) {
                $row->forceFill(['starts_at' => $row->starts_at->copy()->subMicroseconds($length), 'ends_at' => $row->ends_at->copy()->subMicroseconds($length)])->save();
            }
            $boost->forceFill(['status' => ListingBoost::EXPIRED, 'paused_at' => null, 'starts_at' => $now, 'ends_at' => $now])->save();
        }
        $this->audit->record($actor, 'listing_boosts', $boost->id, 'boost.cancelled', $from, ListingBoost::EXPIRED, 'Hoàn tiền trước khi dịch vụ bắt đầu.');
    }

    /** Ghi nhận đã hoàn xong và báo người bán (sau commit). */
    private function complete(ServiceRefund $refund, ServicePurchase $purchase, ?User $actor): void
    {
        $refund->forceFill(['status' => ServiceRefund::DONE, 'refunded_at' => now()])->save();
        $from = $purchase->status;
        $purchase->forceFill(['status' => ServicePurchase::REFUNDED])->save();
        $this->audit->record($actor, 'service_purchases', $purchase->id, 'service.refunded', $from, ServicePurchase::REFUNDED, $refund->method.' '.$refund->amount.' '.$refund->reason);
        $shop = Shop::withTrashed()->findOrFail($purchase->shop_id);
        $this->notifier->owner($shop, 'SERVICE_REFUNDED', 'service-refunded|'.$purchase->id,
            'Sàn đã hoàn '.Money::vnd($refund->amount).' cho dịch vụ "'.$purchase->snapshot['name'].'". Lý do: '.$refund->reason, '/seller/services');
    }

    /**
     * Gửi yêu cầu hoàn tiền tới ZaloPay và ghi kết quả.
     *
     * The call runs between two transactions. Refused (return_code 2): a new m_refund_id next time. No answer: the same
     * one again, so a refund ZaloPay already made is not made twice.
     */
    public function send(ServiceRefund $refund): ServiceRefund
    {
        $claimed = DB::transaction(function () use ($refund): ?array {
            $purchase = ServicePurchase::findOrFail($refund->service_purchase_id);
            $payment = ServicePayment::whereKey($purchase->payment_id)->lockForUpdate()->firstOrFail();
            ServicePurchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            $locked = ServiceRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === ServiceRefund::DONE || $locked->method !== ServiceRefund::ZALOPAY) {
                return null;
            }
            $attempt = $locked->attempts + 1;
            $reference = $locked->refund_reference ?? now(SellerReportRange::TIMEZONE)->format('ymd').'_'.$payment->gateway_app_id.'_DV'.$locked->id.($attempt > 1 ? 'R'.$attempt : '');
            $locked->forceFill(['status' => ServiceRefund::PENDING, 'attempts' => min(255, $attempt), 'refund_reference' => $reference])->save();

            return [$locked, $payment, $purchase];
        }, 3);
        if ($claimed === null) {
            return $refund->refresh();
        }
        [$locked, $payment, $purchase] = $claimed;
        $result = $this->gateway->refund($payment, $locked->refund_reference, $locked->amount, 'Hoan tien dich vu tin dang '.$purchase->id);

        return DB::transaction(function () use ($locked, $result): ServiceRefund {
            $purchase = ServicePurchase::findOrFail($locked->service_purchase_id);
            ServicePayment::whereKey($purchase->payment_id)->lockForUpdate()->firstOrFail();
            $purchase = ServicePurchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            $refund = ServiceRefund::whereKey($locked->id)->lockForUpdate()->firstOrFail();
            if ($refund->status !== ServiceRefund::PENDING || $refund->refund_reference !== $locked->refund_reference) {
                return $refund;
            }
            $code = $result['return_code'] ?? null;
            $message = is_string($result['return_message'] ?? null) ? mb_substr($result['return_message'], 0, 255) : null;
            $actor = $refund->requested_by ? User::withTrashed()->find($refund->requested_by) : null;
            if ($code === 1 || $code === 3) {
                $refund->forceFill(['gateway_refund_id' => isset($result['refund_id']) ? mb_substr((string) $result['refund_id'], 0, 100) : null,
                    'gateway_message' => $code === 3 ? 'ZaloPay đang xử lý' : $message])->save();
                $this->complete($refund, $purchase, $actor);
            } else {
                $refund->forceFill(['status' => ServiceRefund::FAILED, 'gateway_message' => $message ?? 'Không liên lạc được ZaloPay.',
                    'refund_reference' => $code === 2 ? null : $refund->refund_reference])->save();
                $this->audit->record($actor, 'service_purchases', $purchase->id, 'service.refund_failed', $purchase->status, $purchase->status, $locked->refund_reference.' '.($code ?? 'no answer').' '.$refund->gateway_message);
            }

            return $refund;
        }, 3);
    }

    /**
     * Gửi các yêu cầu hoàn tiền ZaloPay đang chờ (bộ lập lịch).
     *
     * New ones at once; one left without an answer after IN_FLIGHT_MINUTES again; a failed one the platform opened
     * itself again every 10 minutes, at most MAX_ATTEMPTS times. Failed ones an administrator asked for wait for them.
     *
     * @return int how many were sent
     */
    public function sendDue(int $limit = 50): int
    {
        $rows = ServiceRefund::where('method', ServiceRefund::ZALOPAY)->where(fn ($query) => $query
            ->where(fn ($new) => $new->where('status', ServiceRefund::PENDING)->where('attempts', 0))
            ->orWhere(fn ($stuck) => $stuck->where('status', ServiceRefund::PENDING)->where('updated_at', '<', now()->subMinutes(self::IN_FLIGHT_MINUTES)->format('Y-m-d H:i:s.u')))
            ->orWhere(fn ($failed) => $failed->where('status', ServiceRefund::FAILED)->whereNull('requested_by')->where('attempts', '<', self::MAX_ATTEMPTS)
                ->where('updated_at', '<', now()->subMinutes(10)->format('Y-m-d H:i:s.u'))))
            ->orderBy('id')->limit($limit)->get();
        foreach ($rows as $refund) {
            $this->send($refund);
        }

        return $rows->count();
    }
}
