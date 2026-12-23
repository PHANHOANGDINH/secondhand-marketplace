<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Một lượt trả tiền ZaloPay cho dịch vụ tin đăng (bảng payments là của đơn hàng). */
class ServicePayment extends Model
{
    public const PENDING = 'PENDING';

    public const PAID = 'PAID';

    public const FAILED = 'FAILED';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['user_id', 'amount', 'status', 'transaction_reference', 'gateway_app_id', 'gateway_app_time', 'expires_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'gateway_app_id' => 'integer', 'gateway_app_time' => 'integer', 'is_sample' => 'boolean', 'gateway_requested_at' => 'datetime', 'paid_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function purchase(): HasOne
    {
        return $this->hasOne(ServicePurchase::class, 'payment_id');
    }
}
