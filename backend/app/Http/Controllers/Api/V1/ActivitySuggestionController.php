<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\RecommendationListRequest;
use App\Http\Resources\ProductResource;
use App\Http\Resources\ShopResource;
use App\Services\ActivitySuggestionService;

/** Gợi ý cho bạn: sản phẩm và gian hàng theo 10 thao tác gần nhất. */
class ActivitySuggestionController extends Controller
{
    public function __construct(private ActivitySuggestionService $suggestions) {}

    public function index(RecommendationListRequest $request): array
    {
        $result = $this->suggestions->forUser($request->user('sanctum'), $request->integer('limit', 12));

        return ['data' => [
            'products' => ProductResource::collection($result['products'])->resolve($request),
            'shops' => ShopResource::collection($result['shops'])->resolve($request),
            'personalized' => $result['personalized'],
        ]];
    }
}
