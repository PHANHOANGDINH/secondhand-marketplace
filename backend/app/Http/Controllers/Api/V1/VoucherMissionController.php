<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\VoucherMissionRequest;
use App\Http\Requests\Domain\VoucherMissionStatusRequest;
use App\Http\Resources\VoucherMissionResource;
use App\Models\Shop;
use App\Models\Voucher;
use App\Models\VoucherMission;
use App\Services\VoucherMissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * API nhiệm vụ nhận voucher.
 *
 * Missions of the seller's shop, and platform missions for administrators.
 */
class VoucherMissionController extends Controller
{
    /** Gian hàng của người đang đăng nhập. */
    private function shop(DomainRequest $request): Shop
    {
        $shop = Shop::where('owner_id', $request->user()->id)->first();
        abort_unless($shop !== null, 404);

        return $shop;
    }

    /** Nhiệm vụ của gian hàng. */
    public function sellerIndex(DomainRequest $request): AnonymousResourceCollection
    {
        return VoucherMissionResource::collection(VoucherMission::where('shop_id', $this->shop($request)->id)->with('shop')->latest('id')->limit(100)->get());
    }

    /** Tạo nhiệm vụ của gian hàng. */
    public function sellerStore(VoucherMissionRequest $request, VoucherMissionService $missions): JsonResponse
    {
        $shop = $this->shop($request);
        abort_unless(in_array($shop->status->value, ['ACTIVE'], true), 409, 'Only an active shop can run missions.');

        return (new VoucherMissionResource($missions->create($request->user(), $shop, $request->validated())->load('shop')))->response()->setStatusCode(201);
    }

    /** Bật hoặc tắt nhiệm vụ của gian hàng. */
    public function sellerStatus(VoucherMissionStatusRequest $request, VoucherMission $voucherMission, VoucherMissionService $missions): VoucherMissionResource
    {
        abort_unless((int) $voucherMission->shop_id === (int) $this->shop($request)->id, 404);

        return new VoucherMissionResource($missions->setStatus($request->user(), $voucherMission, $request->validated('expected_status'), $request->validated('status'))->load('shop'));
    }

    /** Nhiệm vụ của sàn. */
    public function adminIndex(DomainRequest $request): AnonymousResourceCollection
    {
        return VoucherMissionResource::collection(VoucherMission::with('shop')->latest('id')->limit(200)->get());
    }

    /** Tạo nhiệm vụ của sàn. */
    public function adminStore(VoucherMissionRequest $request, VoucherMissionService $missions): JsonResponse
    {
        return (new VoucherMissionResource($missions->create($request->user(), null, $request->validated())))->response()->setStatusCode(201);
    }

    /** Bật hoặc tắt nhiệm vụ của sàn. */
    public function adminStatus(VoucherMissionStatusRequest $request, VoucherMission $voucherMission, VoucherMissionService $missions): VoucherMissionResource
    {
        // Administrators switch platform missions; a shop's missions belong to its owner.
        abort_unless($voucherMission->scope === Voucher::PLATFORM, 404);

        return new VoucherMissionResource($missions->setStatus($request->user(), $voucherMission, $request->validated('expected_status'), $request->validated('status')));
    }
}
