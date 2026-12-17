<?php

namespace App\Models;

use App\Enums\ShopSanctionType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một chế tài của gian hàng: còn hiệu lực khi chưa gỡ và chưa hết hạn. */
class ShopSanction extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['shop_id', 'report_id', 'type', 'reason', 'starts_at', 'ends_at', 'created_by'];

    protected function casts(): array
    {
        return ['type' => ShopSanctionType::class, 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'lifted_at' => 'datetime'];
    }

    /** Đang có hiệu lực. A warning is a record only: it is never "in force". */
    public function scopeInForce(Builder $query): Builder
    {
        return $query->whereNull('lifted_at')->where('type', '!=', ShopSanctionType::WARNING->value)
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()->format('Y-m-d H:i:s.u')));
    }

    public function isInForce(): bool
    {
        return $this->lifted_at === null && $this->type !== ShopSanctionType::WARNING && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }
}
