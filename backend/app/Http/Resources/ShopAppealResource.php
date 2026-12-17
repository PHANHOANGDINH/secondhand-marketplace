<?php

namespace App\Http\Resources;

use App\Services\ShopSanctionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Dữ liệu kháng nghị. */
class ShopAppealResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'status' => $this->status->value,
            'message' => $this->message,
            'admin_note' => $this->admin_note,
            'decided_at' => $this->decided_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'sanction_id' => $this->sanction_id ? (string) $this->sanction_id : null,
            'sanction' => $this->whenLoaded('sanction', fn () => $this->sanction ? ShopSanctionService::present($this->sanction) : null),
            'shop' => $this->whenLoaded('shop', fn () => ['id' => (string) $this->shop->id, 'name' => $this->shop->name, 'slug' => $this->shop->slug, 'status' => $this->shop->status->value, 'moderation_reason' => $this->shop->moderation_reason]),
            'owner' => $this->whenLoaded('owner', fn () => ['id' => (string) $this->owner->id, 'name' => $this->owner->name, 'email' => $this->owner->email]),
        ];
    }
}
