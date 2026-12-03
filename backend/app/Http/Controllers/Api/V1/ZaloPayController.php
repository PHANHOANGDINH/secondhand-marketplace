<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\RetryZaloPayRequest;
use App\Http\Requests\Domain\ZaloPayCallbackRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderSummary;
use App\Services\ZaloPayService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** API thanh toán ZaloPay. */
class ZaloPayController extends Controller
{
    /** Thanh toán lại. */
    public function retry(RetryZaloPayRequest $request, Order $order, ZaloPayService $service): OrderResource
    {
        $channels = $request->input('preferred_payment_method', []);
        sort($channels);
        $service->retry($request->user(), $order, strtolower($request->header('Idempotency-Key')), $channels);

        return new OrderResource($order->load(OrderSummary::RELATIONS));
    }

    /** Hỏi lại trạng thái thanh toán. */
    public function sync(DomainRequest $request, Order $order, ZaloPayService $service): OrderResource
    {
        Gate::authorize('view', $order);
        abort_unless($order->payment_method === PaymentMethod::ZALOPAY, 409, 'This order does not use ZaloPay.');
        $payment = $order->payments()->latest('attempt_number')->firstOrFail();
        $service->sync($payment);

        return new OrderResource($order->load(OrderSummary::RELATIONS));
    }

    /** Nhận kết quả ZaloPay gửi về. */
    public function callback(ZaloPayCallbackRequest $request, ZaloPayService $service): JsonResponse
    {
        try {
            $code = $service->callback($request->validated());
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) !== 1062) {
                throw $exception;
            }
            $code = -1;
        }

        // Always HTTP 200: 1 accepted, 2 already processed, -1 rejected.
        return response()->json(['return_code' => $code, 'return_message' => [1 => 'Accepted', 2 => 'Already processed'][$code] ?? 'Invalid payment']);
    }
}
