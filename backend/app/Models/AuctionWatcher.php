<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Người theo dõi một phiên đấu giá. */
class AuctionWatcher extends Model
{
    protected $fillable = ['auction_id', 'user_id'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['start_reminded_at' => 'datetime', 'end_reminded_at' => 'datetime'];
    }

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class);
    }
}
