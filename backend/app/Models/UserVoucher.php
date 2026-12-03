<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Voucher trong kho của người mua.
 *
 * A voucher in a buyer's wallet: saved from a shop page, or earned by a mission.
 */
class UserVoucher extends Model
{
    public const SAVED = 'SAVED';

    public const MISSION = 'MISSION';

    protected $fillable = ['user_id', 'voucher_id', 'source', 'mission_id', 'shop_order_id'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }
}
