<?php

namespace App\Http\Resources;

use App\Models\ServicePurchase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Một lượt mua dịch vụ, theo đúng gói lúc mua. */
class ServicePurchaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => (string) $this->id, 'status' => $this->status, 'amount' => $this->amount, 'package' => $this->snapshot,
            'product' => $this->product ? ['id' => (string) $this->product->id, 'name' => $this->product->name, 'slug' => $this->product->slug] : null,
            'order_url' => $this->status === ServicePurchase::PENDING && $this->payment->expires_at->isFuture() ? $this->payment->order_url : null,
            'paid_at' => $this->payment->paid_at?->toISOString(), 'created_at' => $this->created_at?->toISOString(),
            'refund' => $this->refund ? ['status' => $this->refund->status, 'method' => $this->refund->method, 'reason' => $this->refund->reason, 'refunded_at' => $this->refund->refunded_at?->toISOString()] : null];
    }
}
