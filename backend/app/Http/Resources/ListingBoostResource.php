<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Một dịch vụ đang chạy hoặc đã xong. */
class ListingBoostResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => (string) $this->id, 'type' => $this->type->value, 'mall_tier' => $this->mall_tier?->value, 'name' => $this->purchase->snapshot['name'], 'status' => $this->status,
            'product' => $this->product ? ['id' => (string) $this->product->id, 'name' => $this->product->name, 'slug' => $this->product->slug, 'status' => $this->product->status->value] : null,
            'starts_at' => $this->starts_at->toISOString(), 'ends_at' => $this->ends_at?->toISOString(), 'paused_at' => $this->paused_at?->toISOString(),
            'bump_count' => $this->purchase->snapshot['bump_count'], 'remaining_bumps' => $this->remaining_bumps, 'next_bump_at' => $this->next_bump_at?->toISOString(),
            'refund_status' => $this->purchase->refund?->status];
    }
}
