<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Dữ liệu báo chuyển khoản phí sàn. */
class FeePaymentClaimResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'shop' => ['id' => (string) $this->shop_id, 'name' => $this->shop?->name],
            'amount' => (string) $this->amount,
            'reference' => $this->reference,
            'note' => $this->note,
            'status' => $this->status,
            'review_reason' => $this->review_reason,
            // Relative: the image is loaded with the session cookie, from the same origin as the page.
            'receipt_url' => $this->receipt_path ? '/api/v1/finance/fee-claims/'.$this->id.'/receipt' : null,
            'created_at' => $this->created_at?->toISOString(),
            'reviewed_at' => $this->reviewed_at?->toISOString(),
        ];
    }
}
