<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Dữ liệu nhiệm vụ nhận voucher. */
class VoucherMissionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id, 'scope' => $this->scope, 'title' => $this->title,
            'shop' => $this->shop ? ['id' => (string) $this->shop->id, 'name' => $this->shop->name, 'slug' => $this->shop->slug] : null,
            'min_order_amount' => $this->min_order_amount, 'reward_type' => $this->reward_type, 'reward_value' => $this->reward_value,
            'reward_max_discount' => $this->reward_max_discount, 'reward_min_order' => $this->reward_min_order, 'valid_days' => $this->valid_days,
            'max_awards' => $this->max_awards, 'awarded_count' => $this->awarded_count, 'status' => $this->status,
            'starts_at' => $this->starts_at->toISOString(), 'ends_at' => $this->ends_at->toISOString(), 'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
