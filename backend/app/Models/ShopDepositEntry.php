<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một biến động ký quỹ của gian hàng chính thức.
 *
 * One deposit movement (signed): DEPOSIT paid through ZaloPay (+), OFFSET against the fee owed (−), REFUND paid back
 * after the shop closed (−). The balance is always the sum; it is never stored.
 */
class ShopDepositEntry extends Model
{
    public const DEPOSIT = 'DEPOSIT';

    public const OFFSET = 'OFFSET';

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
