<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hoàn tiền một lượt mua dịch vụ.
 *
 * ZALOPAY: sent through ZaloPay's refund API (refund_reference is the m_refund_id). MANUAL: the platform paid the money
 * back outside ZaloPay and an administrator recorded it. requested_by is empty for a refund the platform decided itself.
 */
class ServiceRefund extends Model
{
    public const PENDING = 'PENDING';

    public const DONE = 'DONE';

    public const FAILED = 'FAILED';

    public const ZALOPAY = 'ZALOPAY';

    public const MANUAL = 'MANUAL';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['service_purchase_id', 'amount', 'reason', 'method', 'status', 'requested_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'attempts' => 'integer', 'refunded_at' => 'datetime'];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(ServicePurchase::class, 'service_purchase_id');
    }
}
