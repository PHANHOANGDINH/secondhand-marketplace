<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\PriceSuggestionRequest;
use App\Services\PriceSuggestionService;

/** API gợi ý giá cho tin đăng. */
class PriceSuggestionController extends Controller
{
    /**
     * Trả về khoảng giá gợi ý.
     *
     * A price range for the listing being written, from similar items sold and listed on the marketplace.
     */
    public function __invoke(PriceSuggestionRequest $request, PriceSuggestionService $service): array
    {
        return ['data' => $service->suggest($request->integer('category_id'), $request->input('condition'), (string) $request->input('name', ''), $request->filled('exclude_id') ? $request->integer('exclude_id') : null)];
    }
}
