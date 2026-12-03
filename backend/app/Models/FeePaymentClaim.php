<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Báo đã chuyển khoản phí sàn của người bán.
 *
 * A seller says they paid the platform fee by bank transfer; an administrator confirms or rejects it.
 */
class FeePaymentClaim extends Model
{
    public const PENDING = 'PENDING';

    public const CONFIRMED = 'CONFIRMED';

    public const REJECTED = 'REJECTED';

    protected $fillable = ['shop_id', 'submitted_by', 'amount', 'reference', 'note', 'receipt_path', 'status'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'reviewed_at' => 'datetime'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }
}
