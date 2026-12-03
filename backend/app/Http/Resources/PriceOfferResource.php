<?php

namespace App\Http\Resources;

use App\Services\PriceOfferService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Dữ liệu thương lượng giá. */
class PriceOfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $seller = $request->is('api/v1/seller/*');
        $product = $this->product;
        $primary = $product?->relationLoaded('images') ? $product->images->firstWhere('is_primary', true) : null;
        $live = $this->isLive();

        return [
            'id' => (string) $this->id,
            // A row the scheduler has not closed yet already reads as expired.
            'status' => $this->status->open() && ! $live ? 'EXPIRED' : $this->status->value,
            'quantity' => $this->quantity,
            'list_price' => $this->list_price, 'buyer_price' => $this->buyer_price, 'seller_price' => $this->seller_price, 'agreed_price' => $this->agreed_price,
            'message' => $this->message, 'seller_note' => $this->seller_note,
            'held' => $this->held && $live, 'rounds' => $this->rounds,
            'expires_at' => $this->expires_at->toISOString(),
            'order_id' => $this->order_id === null ? null : (string) $this->order_id,
            'actions' => PriceOfferService::actions($this->resource, $seller ? 'seller' : 'buyer'),
            'product' => $product ? ['id' => (string) $product->id, 'name' => $product->name, 'slug' => $product->slug, 'price' => $product->price, 'stock_quantity' => $product->stock_quantity, 'image_url' => $primary ? (new ProductImageResource($primary))->resolve()['url'] : null] : null,
            'shop' => $this->shop ? ['id' => (string) $this->shop->id, 'name' => $this->shop->name, 'slug' => $this->shop->slug] : null,
            'buyer' => $seller && $this->buyer ? ['id' => (string) $this->buyer->id, 'name' => $this->buyer->name, 'follows_product' => (bool) ($this->resource->getAttributes()['buyer_follows'] ?? false)] : null,
            'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
