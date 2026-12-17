<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Nhắc tôi" một phiên đấu giá sắp mở: nhắc 15 phút trước và lúc phiên mở. */
class AuctionReminder extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['user_id', 'auction_id', 'remind_at'];

    protected function casts(): array
    {
        return ['remind_at' => 'datetime', 'sent_at' => 'datetime', 'opened_sent_at' => 'datetime'];
    }

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class);
    }
}
