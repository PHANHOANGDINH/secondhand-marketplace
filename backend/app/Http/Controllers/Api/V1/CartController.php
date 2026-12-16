<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserActivityAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\StoreCartItemRequest;
use App\Http\Requests\Domain\UpdateCartItemRequest;
use App\Http\Resources\CartItemResource;
use App\Http\Resources\CartResource;
use App\Models\CartItem;
use App\Services\CartService;
use App\Services\UserActivityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** API giỏ hàng. */
class CartController extends Controller
{
    public function __construct(private CartService $service, private UserActivityService $activities) {}

    /** Xem giỏ hàng. */
    public function show(DomainRequest $request): CartResource
    {
        return new CartResource($this->service->read($request->user()));
    }

    /** Thêm sản phẩm vào giỏ. */
    public function store(StoreCartItemRequest $request): JsonResponse
    {
        $result = $this->service->add($request->user(), $request->integer('product_id'), $request->integer('quantity'));
        $this->activities->record($request->user(), UserActivityAction::ADD_TO_CART, $request->integer('product_id'));

        return (new CartItemResource($result['item']))->response()->setStatusCode($result['created'] ? 201 : 200);
    }

    /** Đổi số lượng. */
    public function update(UpdateCartItemRequest $request, CartItem $item): CartItemResource
    {
        return new CartItemResource($this->service->update($request->user(), $item, $request->integer('quantity')));
    }

    /** Bỏ một món khỏi giỏ. */
    public function destroy(DomainRequest $request, CartItem $item): Response
    {
        $this->service->remove($request->user(), $item);

        return response()->noContent();
    }

    /** Xóa sạch giỏ hàng. */
    public function clear(DomainRequest $request): Response
    {
        $this->service->clear($request->user());

        return response()->noContent();
    }
}
