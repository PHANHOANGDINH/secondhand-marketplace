<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ShopAppealStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DecideShopAppealRequest;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\ShopAppealListRequest;
use App\Http\Requests\Domain\StoreShopAppealRequest;
use App\Http\Resources\ShopAppealResource;
use App\Models\Shop;
use App\Models\ShopAppeal;
use App\Services\ShopAppealService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** API kháng nghị gian hàng bị khóa. */
class ShopAppealController extends Controller
{
    /**
     * Tình trạng và lịch sử kháng nghị.
     *
     * The owner's own shop: suspension reason, upheld reports, appeals and whether a new one may be sent.
     */
    public function sellerShow(DomainRequest $request, ShopAppealService $service): array
    {
        $shop = Shop::where('owner_id', $request->user()->id)->first();
        abort_unless($shop !== null, 404);
        $overview = $service->overview($shop);
        $overview['appeals'] = ShopAppealResource::collection($overview['appeals']);

        return ['data' => $overview];
    }

    /** Gửi kháng nghị. */
    public function sellerStore(StoreShopAppealRequest $request, ShopAppealService $service): JsonResponse
    {
        return (new ShopAppealResource($service->submit($request->user(), $request->validated('message'), $request->validated('sanction_id'))))->response()->setStatusCode(201);
    }

    /** Danh sách kháng nghị. */
    public function adminIndex(ShopAppealListRequest $request): AnonymousResourceCollection
    {
        $query = ShopAppeal::with(['shop', 'owner', 'sanction'])->latest('id');
        $query->where('status', ShopAppealStatus::from($request->input('status', ShopAppealStatus::PENDING->value)));

        return ShopAppealResource::collection($query->paginate($request->integer('per_page', 20))->withQueryString());
    }

    /** Chấp nhận hoặc từ chối. */
    public function adminDecide(DecideShopAppealRequest $request, ShopAppeal $shopAppeal, ShopAppealService $service): ShopAppealResource
    {
        return new ShopAppealResource($service->decide($request->user(), $shopAppeal, $request->validated())->load(['shop', 'owner', 'sanction']));
    }
}
