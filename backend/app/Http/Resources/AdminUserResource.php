<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Dữ liệu người dùng cho quản trị viên. */
class AdminUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => (string) $this->id, 'name' => $this->name, 'email' => $this->email, 'role' => $this->role->value, 'status' => $this->status->value, 'archived' => $this->trashed(), 'can_moderate' => $request->user()->can('moderate', $this->resource), 'created_at' => $this->created_at?->toISOString()];
    }
}
