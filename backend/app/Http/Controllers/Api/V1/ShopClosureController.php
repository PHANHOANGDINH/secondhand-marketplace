<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\ShopClosureRequest;
use App\Http\Resources\ManagedShopResource;
use App\Services\ShopClosureService;

/** API người bán đóng và mở lại gian hàng của mình. */
class ShopClosureController extends Controller
{
    /** Đóng gian hàng. */
    public function close(ShopClosureRequest $request, ShopClosureService $closures): ManagedShopResource
    {
        return new ManagedShopResource($closures->close($request->user(), $request->validated()));
    }

    /** Mở lại gian hàng. */
    public function reopen(ShopClosureRequest $request, ShopClosureService $closures): ManagedShopResource
    {
        return new ManagedShopResource($closures->reopen($request->user(), $request->validated()));
    }
}
