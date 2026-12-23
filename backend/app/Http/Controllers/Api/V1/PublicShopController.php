<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain;
use App\Http\Resources\ShopResource;
use App\Services\ShopService;
use App\Services\UserActivityService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** API gian hàng công khai. */
class PublicShopController extends Controller
{
    public function __construct(private ShopService $service, private UserActivityService $activities) {}

    /** Danh sách gian hàng. */
    public function index(Domain\ShopListRequest $request): AnonymousResourceCollection
    {
        $query = $this->service->publicQuery()->withMallRank();
        $search = $request->validated('search');
        if ($search !== null && $search !== '') {
            $query->whereRaw("name LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%']);
        }
        if ($request->boolean('mall')) {
            $query->whereHas('proBoosts');
        }
        if ($request->boolean('trusted')) {
            $query->whereNotNull('trusted_at');
        }

        return ShopResource::collection($query->orderByDesc('id')->paginate($request->integer('per_page', 20))->withQueryString());
    }

    /** Chi tiết gian hàng. */
    public function show(string $slug): ShopResource
    {
        $shop = $this->service->publicQuery()->withMallRank()->where('slug', $slug)->firstOrFail();
        $this->activities->viewedShop(request()->user('sanctum'), $shop);

        return new ShopResource($shop);
    }
}
