<?php

namespace App\Http\Resources;

use App\Services\ReturnService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Dữ liệu yêu cầu trả hàng.
 *
 * A return as one side sees it. `role` (buyer, seller, admin) decides the offered actions (none for admins, who
 * only look) and whether the buyer's refund account is shown: only to the seller who pays it and to admins.
 * The older dispute fields stay for requests from before the change.
 */
class ReturnRequestResource extends JsonResource
{
    public function __construct($resource, private string $role = 'buyer')
    {
        parent::__construct($resource);
    }

    public static function forRole(iterable $rows, string $role): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = new self($row, $role);
        }

        return $out;
    }

    public function toArray(Request $request): array
    {
        $item = $this->orderItem;
        $order = $this->shopOrder?->order;

        return [
            'id' => (string) $this->id,
            'order_item_id' => (string) $this->order_item_id,
            'shop_order_id' => (string) $this->shop_order_id,
            'order_id' => $order ? (string) $order->id : null,
            'order_code' => $order?->order_code,
            'payment_method' => $order?->payment_method->value,
            'shop' => $this->shopOrder?->shop ? ['id' => (string) $this->shopOrder->shop->id, 'name' => $this->shopOrder->shop->name] : null,
            'product_name' => $item?->product_name,
            'product_image_url' => $item ? ($item->product_image === 'placeholders/product.svg' ? asset('placeholders/product.svg') : Storage::disk('public')->url($item->product_image)) : null,
            'status' => $this->status->value,
            'reason' => $this->reason->value,
            'seller_fault_reason' => $this->reason->sellerFault(),
            'description' => $this->description,
            'quantity' => $this->quantity,
            'item_amount' => $this->item_amount,
            'fee_payer' => $this->fee_payer,
            'fee_amount' => $this->fee_amount,
            'refund_amount' => $this->refund_amount,
            'refund_account' => $this->when($this->role !== 'buyer', fn () => $this->refund_account),
            'evidence_urls' => array_map(fn (int $index): string => url('/api/v1/returns/'.$this->id.'/evidence/'.$index), array_keys($this->evidence ?? [])),
            'respond_by' => $this->respond_by?->toISOString(),
            'seller_note' => $this->seller_note,
            'dispute_reason' => $this->dispute_reason,
            'admin_note' => $this->admin_note,
            'admin_decided' => $this->admin_decided_at !== null,
            'return_carrier' => $this->return_carrier,
            'return_tracking_code' => $this->return_tracking_code,
            'refund_reference' => $this->refund_reference,
            'refund_paid_by' => $this->refund_paid_by,
            'actions' => ReturnService::actionsFor($this->resource, $this->role, $order),
            'created_at' => $this->created_at?->toISOString(),
            'responded_at' => $this->responded_at?->toISOString(),
            'disputed_at' => $this->disputed_at?->toISOString(),
            'shipped_back_at' => $this->shipped_back_at?->toISOString(),
            'received_at' => $this->received_at?->toISOString(),
            'refunded_at' => $this->refunded_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
        ];
    }
}
