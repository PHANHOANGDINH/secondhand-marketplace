<?php

namespace App\Models;

use App\Enums\ShopAppealStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kháng nghị mở lại gian hàng. */
class ShopAppeal extends Model
{
    protected $fillable = ['shop_id', 'owner_id', 'status', 'message'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['status' => ShopAppealStatus::class, 'decided_at' => 'datetime'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }
}
