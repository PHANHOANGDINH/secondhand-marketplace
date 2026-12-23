<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Dữ liệu gian hàng công khai. */
class ShopResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // The cover and the introduction are shown while the Pro package runs; they are kept when it ends.
        $tier = array_key_exists('mall_rank', $this->resource->getAttributes()) ? $this->resource->mallTier() : null;
        $pro = $tier !== null;

        return ['id' => (string) $this->id, 'name' => $this->name, 'slug' => $this->slug, 'description' => $this->description, 'province_code' => $this->province_code, 'province_name' => $this->province_code === null ? null : config('provinces.list.'.$this->province_code), 'logo_path' => $this->logo_path, 'logo_url' => $this->logoUrl(), 'status' => $this->status->value, 'is_trusted' => $this->trusted_at !== null, 'is_pro' => $pro, 'mall_tier' => $tier?->value, 'cover_url' => $pro ? $this->coverUrl() : null, 'introduction' => $pro ? $this->introduction : null, 'created_at' => $this->created_at?->toISOString()];
    }
}
