<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain;
use App\Http\Resources\ManagedShopResource;
use App\Models\Shop;
use App\Models\ShopDepositPayment;
use App\Services\CommissionService;
use App\Services\ShopClosureService;
use App\Services\ShopDepositService;
use Illuminate\Http\JsonResponse;

/**
 * API ký quỹ gian hàng, đóng/mở lại gian hàng và hoàn ký quỹ.
 *
 * The seller pays the deposit through ZaloPay and closes or reopens the shop; administrators record the refund of a
 * closed shop's deposit (paid by hand).
 */
class ShopDepositController extends Controller
{
    /** Mở một lượt nộp ký quỹ qua ZaloPay. */
    public function store(Domain\ShopDepositRequest $request, ShopDepositService $deposits): JsonResponse
    {
        return response()->json(['data' => $this->payment($deposits->start($request->user(), $request->validated('amount')))], 201);
    }

    /** Hỏi lại ZaloPay kết quả một lượt nộp ký quỹ của mình. */
    public function sync(Domain\DomainRequest $request, ShopDepositPayment $depositPayment, ShopDepositService $deposits): array
    {
        abort_unless($depositPayment->user_id === $request->user()->id, 404);

        return ['data' => $this->payment($deposits->sync($depositPayment)), 'balance' => ShopDepositService::balance($depositPayment->shop_id)];
    }

    /** Đóng gian hàng. */
    public function close(Domain\ShopClosureRequest $request, ShopClosureService $closures): ManagedShopResource
    {
        return new ManagedShopResource($closures->close($request->user(), $request->validated()));
    }

    /** Mở lại gian hàng. */
    public function reopen(Domain\ShopClosureRequest $request, ShopClosureService $closures): ManagedShopResource
    {
        return new ManagedShopResource($closures->reopen($request->user(), $request->validated()));
    }

    /** Ký quỹ của các gian hàng đã đóng đang chờ hoàn. */
    public function refunds(Domain\DomainRequest $request): array
    {
        return ['data' => array_map(fn (array $row): array => ['shop' => ['id' => (string) $row['shop']->id, 'name' => $row['shop']->name, 'slug' => $row['shop']->slug],
            'balance' => $row['balance'], 'fee_owed' => $row['fee_owed'], 'closed_at' => $row['shop']->closed_at?->toISOString(), 'refund_due_at' => $row['shop']->deposit_refund_due_at?->toISOString()], ShopDepositService::refundsDue())];
    }

    /** Ghi nhận đã hoàn ký quỹ. */
    public function refund(Domain\DepositRefundRequest $request, Shop $shop, ShopDepositService $deposits): JsonResponse
    {
        $entry = $deposits->refund($request->user(), $shop, $request->validated());

        return response()->json(['data' => ['id' => (string) $entry->id, 'amount' => bcmul((string) $entry->amount, '-1', 2), 'reference' => $entry->reference, 'balance' => ShopDepositService::balance($shop->id), 'fee_owed' => CommissionService::position($shop->id)['fee']]], 201);
    }

    /** Dữ liệu một lượt nộp (chỉ đường dẫn thanh toán của ZaloPay). */
    private function payment(ShopDepositPayment $payment): array
    {
        return ['id' => (string) $payment->id, 'amount' => (string) $payment->amount, 'status' => $payment->status, 'order_url' => $payment->status === ShopDepositPayment::PENDING ? $payment->order_url : null,
            'expires_at' => $payment->expires_at?->toISOString(), 'paid_at' => $payment->paid_at?->toISOString()];
    }
}
