<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\FreeBumpRequest;
use App\Http\Requests\Domain\ListingReportRequest;
use App\Http\Requests\Domain\ShopIntroductionRequest;
use App\Http\Requests\Domain\StoreServicePurchaseRequest;
use App\Http\Requests\Domain\UploadAvatarRequest;
use App\Http\Resources\ListingBoostResource;
use App\Http\Resources\ServicePackageResource;
use App\Http\Resources\ServicePurchaseResource;
use App\Models\ListingBoost;
use App\Models\ServicePackage;
use App\Models\ServicePurchase;
use App\Models\Shop;
use App\Models\User;
use App\Services\AuctionCreditService;
use App\Services\ListingBoostService;
use App\Services\ListingStats;
use App\Services\ServicePurchaseService;
use App\Services\ShopService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** API "Dịch vụ của tôi": gói đang bán, mua, dịch vụ đang chạy, lịch sử, trang gian hàng Mall. */
class SellerServiceController extends Controller
{
    private function shop(User $user): Shop
    {
        return Shop::where('owner_id', $user->id)->firstOrFail();
    }

    /** Dịch vụ đang chạy và gần đây (kèm hiệu quả), lịch sử mua. */
    public function index(Request $request, ListingStats $stats): JsonResponse
    {
        $shop = $this->shop($request->user());
        $running = ListingBoost::where('shop_id', $shop->id)->whereIn('status', [ListingBoost::ACTIVE, ListingBoost::PAUSED])->with(['product', 'purchase.refund'])->orderBy('starts_at')->orderBy('id')->get();
        $ended = ListingBoost::where('shop_id', $shop->id)->where('status', ListingBoost::EXPIRED)->with(['product', 'purchase.refund'])->latest('ends_at')->latest('id')->limit(20)->get();
        $boosts = $running->concat($ended);
        $effects = $stats->effects($boosts);
        $purchases = ServicePurchase::where('shop_id', $shop->id)->with(['payment', 'product', 'refund'])->latest('id')->limit(50)->get();

        return response()->json(['data' => [
            'refusal' => ServicePurchaseService::refusal($shop),
            'shop' => ['id' => (string) $shop->id, 'name' => $shop->name, 'slug' => $shop->slug, 'is_pro' => $shop->mallTier() !== null, 'mall_tier' => $shop->mallTier()?->value, 'cover_url' => $shop->coverUrl(), 'introduction' => $shop->introduction,
                'free_bumps' => ListingBoostService::freeBumps($shop), 'auction_credits' => app(AuctionCreditService::class)->summary($shop)],
            'boosts' => $boosts->map(fn (ListingBoost $boost): array => [...(new ListingBoostResource($boost))->resolve($request), 'effect' => $effects[$boost->id] ?? null])->values(),
            'purchases' => ServicePurchaseResource::collection($purchases)->resolve($request),
        ]]);
    }

    /** Các gói đang bán. */
    public function packages(): AnonymousResourceCollection
    {
        return ServicePackageResource::collection(ServicePackage::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get());
    }

    /** Mua một gói: trả về đường dẫn thanh toán ZaloPay. */
    public function store(StoreServicePurchaseRequest $request, ServicePurchaseService $purchases): JsonResponse
    {
        return (new ServicePurchaseResource($purchases->start($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    /** Hỏi lại ZaloPay sau khi người bán quay về. */
    public function sync(Request $request, ServicePurchase $purchase, ServicePurchaseService $purchases): ServicePurchaseResource
    {
        abort_unless($purchase->user_id === $request->user()->id, 404);

        return new ServicePurchaseResource($purchases->sync($purchase));
    }

    /** Dùng một lượt đẩy tin miễn phí của gian hàng Mall. */
    public function freeBump(FreeBumpRequest $request, ListingBoostService $boosts): JsonResponse
    {
        return response()->json(['data' => ['free_bumps' => $boosts->freeBump($request->user(), $request->validated('product_id'))]]);
    }

    /** Lượt xem, lượt nhấp từng tin (Cửa hàng Pro). */
    public function report(ListingReportRequest $request, ListingStats $stats): JsonResponse
    {
        $shop = $this->shop($request->user());
        abort_unless($shop->proBoosts()->exists(), 403, 'Báo cáo này dành cho gian hàng Mall.');
        $days = $request->integer('days', 30);

        return response()->json(['data' => ['days' => $days, 'since' => ListingStats::since()?->toDateString(), 'listings' => $stats->report($shop, $days)]]);
    }

    /** Lời giới thiệu trên trang gian hàng (Cửa hàng Pro). */
    public function introduce(ShopIntroductionRequest $request, ShopService $shops): JsonResponse
    {
        return $this->page($shops->setIntroduction($request->user(), $this->shop($request->user()), $request->validated('introduction')));
    }

    /** Đổi ảnh bìa (Cửa hàng Pro). */
    public function uploadCover(UploadAvatarRequest $request, ShopService $shops): JsonResponse
    {
        return $this->page($shops->replaceCover($request->user(), $this->shop($request->user()), $request->file('avatar')));
    }

    /** Gỡ ảnh bìa. */
    public function removeCover(Request $request, ShopService $shops): JsonResponse
    {
        return $this->page($shops->removeCover($request->user(), $this->shop($request->user())));
    }

    private function page(Shop $shop): JsonResponse
    {
        return response()->json(['data' => ['cover_url' => $shop->coverUrl(), 'introduction' => $shop->introduction]]);
    }
}
