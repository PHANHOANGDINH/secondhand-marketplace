<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Dữ liệu một dòng sổ công nợ. */
class LedgerEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id, 'type' => $this->type, 'payment_method' => $this->payment_method,
            'shop_order_id' => $this->shop_order_id ? (string) $this->shop_order_id : null,
            'order_id' => $this->shopOrder ? (string) $this->shopOrder->order_id : null,
            'order_code' => $this->shopOrder?->order?->order_code,
            'gross' => $this->gross, 'refunds' => $this->refunds, 'platform_subsidy' => $this->platform_subsidy,
            'commission_rate' => $this->commission_rate, 'commission' => $this->commission, 'amount' => $this->amount,
            'reference' => $this->reference, 'note' => $this->note, 'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
