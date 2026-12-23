<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Một lượt mở phiên đấu giá của gian hàng.
 *
 * FREE: the one free credit of a month (month = YYYY-MM, Vietnam time). PAID: bought with a package of type AUCTION,
 * usable until expires_at. auction_id is the auction that used it (NULL: still free to use); revoked_at is set when
 * its purchase was refunded.
 */
class AuctionCredit extends Model
{
    public const FREE = 'FREE';

    public const PAID = 'PAID';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['shop_id', 'kind', 'month', 'slot', 'service_purchase_id', 'expires_at', 'auction_id', 'used_at', 'revoked_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** Đã dùng cho một phiên, hoặc đã hết hạn (lượt mua thêm). */
    public function spent(): bool
    {
        return $this->auction_id !== null || ($this->expires_at !== null && $this->expires_at->isPast());
    }
}
