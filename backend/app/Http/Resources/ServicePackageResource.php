<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Gói dịch vụ đang bán. */
class ServicePackageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => (string) $this->id, 'code' => $this->code, 'name' => $this->name, 'type' => $this->type->value, 'price' => $this->price, 'duration_days' => $this->duration_days,
            'bump_count' => $this->bump_count, 'free_bumps_per_month' => $this->free_bumps_per_month, 'mall_tier' => $this->mall_tier?->value, 'benefits' => $this->benefits];
    }
}
