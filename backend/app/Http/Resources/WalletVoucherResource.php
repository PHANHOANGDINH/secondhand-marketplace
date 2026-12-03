<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dữ liệu voucher trong kho của người mua.
 *
 * A wallet entry: the voucher, where it came from and what it can do now.
 */
class WalletVoucherResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $voucher = $this->voucher;

        return [
            'id' => (string) $this->id, 'source' => $this->source, 'state' => $this->state, 'saved_at' => $this->created_at?->toISOString(),
            'voucher' => [
                'id' => (string) $voucher->id, 'code' => $voucher->code, 'scope' => $voucher->scope,
                'shop' => $voucher->shop ? ['id' => (string) $voucher->shop->id, 'name' => $voucher->shop->name, 'slug' => $voucher->shop->slug] : null,
                'type' => $voucher->type, 'value' => $voucher->value, 'min_order' => $voucher->min_order, 'max_discount' => $voucher->max_discount,
                'starts_at' => $voucher->starts_at->toISOString(), 'ends_at' => $voucher->ends_at->toISOString(),
            ],
        ];
    }
}
