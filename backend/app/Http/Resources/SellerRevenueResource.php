<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Dữ liệu doanh thu của người bán. */
class SellerRevenueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
