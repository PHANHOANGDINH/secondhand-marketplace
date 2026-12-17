<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một lượt nộp ký quỹ qua ZaloPay. */
class ShopDepositPayment extends Model
{
    public const PENDING = 'PENDING';

    public const PAID = 'PAID';

    public const FAILED = 'FAILED';

    protected $fillable = ['user_id', 'shop_id', 'amount', 'status', 'transaction_reference', 'gateway_app_id', 'gateway_app_time', 'gateway_transaction_id', 'order_url', 'gateway_requested_at', 'paid_at', 'expires_at'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'gateway_app_id' => 'integer', 'gateway_app_time' => 'integer', 'gateway_requested_at' => 'datetime', 'paid_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
