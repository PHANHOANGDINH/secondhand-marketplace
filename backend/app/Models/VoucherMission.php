<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nhiệm vụ mua hàng nhận voucher.
 *
 * "Complete an order of at least X (at this shop) and receive a voucher for a later one."
 */
class VoucherMission extends Model
{
    protected $fillable = ['scope', 'shop_id', 'title', 'min_order_amount', 'reward_type', 'reward_value', 'reward_max_discount', 'reward_min_order', 'valid_days', 'max_awards', 'status', 'starts_at', 'ends_at', 'created_by'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'min_order_amount' => 'decimal:2',
            'reward_value' => 'decimal:2',
            'reward_max_discount' => 'decimal:2',
            'reward_min_order' => 'decimal:2',
            'valid_days' => 'integer',
            'max_awards' => 'integer',
            'awarded_count' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }
}
