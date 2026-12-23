<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một biến động ký quỹ thời sàn còn thu ký quỹ (chỉ còn là dữ liệu cũ: sàn không còn giữ hộ hay chuyển tiền).
 *
 * One deposit movement (signed): DEPOSIT paid through ZaloPay (+), TRANSFER from the ZaloPay money the platform
 * still held for the shop (+), OFFSET an order's fee taken from it (−), REFUND paid back after the shop closed (−).
 * The balance is always the sum; it is never stored.
 */
class ShopDepositEntry extends Model
{
    public const REFUND = 'REFUND';

    protected $fillable = ['user_id', 'shop_id', 'type', 'amount', 'reference', 'deposit_payment_id', 'note', 'created_by'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }
}
