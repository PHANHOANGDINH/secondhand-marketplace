<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/** Dữ liệu gian hàng cho chủ gian hàng và quản trị viên. */
class ManagedShopResource extends ShopResource
{
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'archived' => $this->trashed(), 'owner_id' => (string) $this->owner_id, 'moderation_reason' => $this->moderation_reason];
    }
}
