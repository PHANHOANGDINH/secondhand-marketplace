<?php

namespace App\Models;

use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Yêu cầu trả hàng. */
class ReturnRequest extends Model
{
    protected $fillable = ['order_item_id', 'shop_order_id', 'buyer_id', 'shop_id', 'status', 'reason', 'description', 'evidence', 'quantity', 'item_amount', 'fee_payer', 'fee_amount', 'refund_amount', 'refund_account', 'respond_by'];

    protected $hidden = ['refund_account'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'status' => ReturnStatus::class,
            'reason' => ReturnReason::class,
            'evidence' => 'array',
            'quantity' => 'integer',
            'item_amount' => 'decimal:2',
            'fee_amount' => 'decimal:2',
            'refund_amount' => 'decimal:2',
            'respond_by' => 'datetime',
            'admin_decided_at' => 'datetime',
            'responded_at' => 'datetime',
            'disputed_at' => 'datetime',
            'shipped_back_at' => 'datetime',
            'received_at' => 'datetime',
            'refunded_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function shopOrder(): BelongsTo
    {
        return $this->belongsTo(ShopOrder::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id')->withTrashed();
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }
}
