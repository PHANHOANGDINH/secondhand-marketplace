<?php

namespace App\Http\Resources;

use App\Models\SellerLedgerEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Một dòng sổ công nợ khi quản trị viên xem: chỉ phần của sàn.
 *
 * The admin sees what the platform charged or paid; a shop's merchandise revenue (gross, refunds,
 * and the order's balance effect, which is derived from them) stays with the shop.
 */
class AdminLedgerEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $order = $this->type === SellerLedgerEntry::ORDER;

        return [
            'id' => (string) $this->id, 'type' => $this->type, 'payment_method' => $this->payment_method,
            'order_code' => $this->shopOrder?->order?->order_code,
            'commission_rate' => $order ? $this->commission_rate : null, 'commission' => $order ? $this->commission : null,
            'platform_subsidy' => $order ? $this->platform_subsidy : null,
            'amount' => $order ? null : $this->amount,
            'reference' => $this->reference, 'note' => $this->note, 'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
