<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\PriceOfferActionRequest;
use App\Http\Requests\Domain\PriceOfferListRequest;
use App\Http\Requests\Domain\PriceOfferRequest;
use App\Http\Resources\PriceOfferResource;
use App\Models\PriceOffer;
use App\Models\Shop;
use App\Models\Wishlist;
use App\Services\PriceOfferService;
use App\Services\ProductQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * API thương lượng giá.
 *
 * Price negotiation between a buyer and the seller of one product.
 */
class PriceOfferController extends Controller
{
    /**
     * Tình trạng thương lượng trên trang sản phẩm.
     *
     * The product page: the visitor's own negotiation and how many units are held for others.
     */
    public function show(DomainRequest $request, string $product, ProductQuery $products, PriceOfferService $offers): array
    {
        $row = $products->publicVisible()->findOrFail($product);
        $state = $offers->state($request->user('sanctum'), $row);
        $state['offer']?->setRelation('product', $row->load('images'))->load('shop');

        return ['data' => [
            'offer' => $state['offer'] ? new PriceOfferResource($state['offer']) : null,
            'held_for_others' => $state['held_for_others'],
            'available' => $state['available'],
        ]];
    }

    /** Gửi đề nghị giá. */
    public function store(PriceOfferRequest $request, string $product, ProductQuery $products, PriceOfferService $offers): JsonResponse
    {
        $row = $products->publicVisible()->findOrFail($product);
        $offer = $offers->make($request->user(), $row, $request->validated());

        return (new PriceOfferResource($offer->load('shop', 'product.images')))->response()->setStatusCode(201);
    }

    /** Các thương lượng của người mua. */
    public function index(PriceOfferListRequest $request): AnonymousResourceCollection
    {
        return PriceOfferResource::collection($this->listing(PriceOffer::where('buyer_id', $request->user()->id), $request));
    }

    /**
     * Các thương lượng của gian hàng.
     *
     * The seller sees who negotiates and whether that buyer also follows (wishlisted) the product.
     */
    public function sellerIndex(PriceOfferListRequest $request): AnonymousResourceCollection
    {
        $shops = Shop::withTrashed()->where('owner_id', $request->user()->id)->select('id');
        $query = PriceOffer::whereIn('shop_id', $shops)->addSelect(['buyer_follows' => Wishlist::selectRaw('1')->whereColumn('wishlists.user_id', 'price_offers.buyer_id')->whereColumn('wishlists.product_id', 'price_offers.product_id')->limit(1)]);

        return PriceOfferResource::collection($this->listing($query, $request));
    }

    /** Thao tác của người mua. */
    public function buyerAction(PriceOfferActionRequest $request, PriceOffer $priceOffer, PriceOfferService $offers): PriceOfferResource
    {
        return new PriceOfferResource($offers->act($request->user(), $priceOffer, 'buyer', $request->validated())->load('shop', 'product.images'));
    }

    /** Thao tác của người bán. */
    public function sellerAction(PriceOfferActionRequest $request, PriceOffer $priceOffer, PriceOfferService $offers): PriceOfferResource
    {
        return new PriceOfferResource($offers->act($request->user(), $priceOffer, 'seller', $request->validated())->load('shop', 'buyer', 'product.images'));
    }

    /**
     * Phần chung của danh sách thương lượng.
     *
     * Live negotiations first (`?open=1` for only those), then newest first; at most 100.
     */
    private function listing(Builder $query, PriceOfferListRequest $request): Collection
    {
        if ($request->boolean('open')) {
            $query->live();
        }

        return $query->with(['product' => fn ($relation) => $relation->withTrashed(), 'product.images' => fn ($relation) => $relation->where('is_primary', true), 'shop', 'buyer'])
            ->orderByRaw("CASE WHEN status IN ('PENDING', 'COUNTERED', 'ACCEPTED') AND expires_at > ? THEN 0 ELSE 1 END", [now()->format('Y-m-d H:i:s.u')])
            ->latest('id')->limit(100)->get();
    }
}
