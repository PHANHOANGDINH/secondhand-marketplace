<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\AdminServicePurchaseListRequest;
use App\Http\Requests\Domain\RefundServicePurchaseRequest;
use App\Models\AuctionCredit;
use App\Models\ServicePurchase;
use App\Models\ServiceRefund;
use App\Services\SellerReportRange;
use App\Services\ServiceRefundService;
use App\Services\ZaloPayGateway;
use Carbon\CarbonImmutable;

/** API quản trị: các lượt mua dịch vụ tin đăng và hoàn tiền. */
class AdminServicePurchaseController extends Controller
{
    /** Lượt mua theo tháng (giờ Việt Nam), kèm tình trạng hoàn tiền và có hoàn được không. */
    public function index(AdminServicePurchaseListRequest $request, ZaloPayGateway $gateway): array
    {
        $month = $request->validated('month') ?: now(SellerReportRange::TIMEZONE)->format('Y-m');
        $start = CarbonImmutable::parse($month.'-01', SellerReportRange::TIMEZONE)->setTimezone(config('app.timezone'));
        $status = $request->validated('status');
        $open = fn ($query) => $query->whereHas('refund', fn ($refund) => $refund->where('status', '<>', ServiceRefund::DONE));
        $page = ServicePurchase::with(['payment', 'product', 'shop', 'boost.purchase', 'refund', 'credit'])
            ->when($status === 'REFUND_OPEN', $open, fn ($query) => $query->where('created_at', '>=', $start->format('Y-m-d H:i:s.u'))
                ->where('created_at', '<', $start->addMonth()->format('Y-m-d H:i:s.u'))->when($status, fn ($filtered) => $filtered->where('status', $status)))
            ->latest('id')->paginate(30);

        return ['data' => $page->getCollection()->map(function (ServicePurchase $row) use ($gateway): array {
            $refusal = ServiceRefundService::refusal($row, $row->boost, $row->refund, $row->credit);

            return ['id' => (string) $row->id, 'status' => $row->status, 'amount' => $row->amount, 'package' => ['name' => $row->snapshot['name'], 'type' => $row->snapshot['type']],
                'shop' => ['id' => (string) $row->shop_id, 'name' => $row->shop?->name ?? '—'],
                'product' => $row->product ? ['name' => $row->product->name, 'slug' => $row->product->slug] : null,
                'created_at' => $row->created_at->toISOString(), 'paid_at' => $row->payment->paid_at?->toISOString(),
                'boost_status' => $row->boost?->status, 'credit_status' => self::credit($row->credit), 'refundable' => $refusal === null, 'refusal' => $refusal, 'zalopay' => $gateway->canRefund($row->payment),
                'refund' => $row->refund ? ['status' => $row->refund->status, 'method' => $row->refund->method, 'reason' => $row->refund->reason, 'message' => $row->refund->gateway_message,
                    'attempts' => $row->refund->attempts, 'refunded_at' => $row->refund->refunded_at?->toISOString(), 'by_platform' => $row->refund->requested_by === null] : null];
        })->all(), 'meta' => ['month' => $month, 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
            'open_refunds' => ServiceRefund::where('status', '<>', ServiceRefund::DONE)->count()]];
    }

    /** Hoàn tiền một lượt mua (bắt buộc lý do; lặp lại không hoàn thêm). */
    public function refund(RefundServicePurchaseRequest $request, ServicePurchase $purchase, ServiceRefundService $refunds): array
    {
        $refund = $refunds->refund($request->user(), $purchase, $request->validated());

        return ['data' => ['purchase_status' => $purchase->refresh()->status, 'refund' => ['status' => $refund->status, 'method' => $refund->method, 'message' => $refund->gateway_message,
            'refunded_at' => $refund->refunded_at?->toISOString()]]];
    }

    /** Trạng thái lượt mở phiên của lượt mua gói đấu giá (null với gói khác). */
    private static function credit(?AuctionCredit $credit): ?string
    {
        return match (true) {
            $credit === null => null,
            $credit->revoked_at !== null => 'REVOKED',
            $credit->auction_id !== null => 'USED',
            $credit->expires_at->isPast() => 'EXPIRED',
            default => 'UNUSED',
        };
    }
}
