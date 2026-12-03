<?php

namespace App\Models;

use App\Enums\PriceOfferStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một cuộc thương lượng giá. */
class PriceOffer extends Model
{
    protected $fillable = ['product_id', 'buyer_id', 'shop_id', 'status', 'quantity', 'list_price', 'buyer_price', 'seller_price', 'agreed_price', 'message', 'seller_note', 'held', 'expires_at', 'rounds'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'status' => PriceOfferStatus::class,
            'quantity' => 'integer',
            'list_price' => 'decimal:2',
            'buyer_price' => 'decimal:2',
            'seller_price' => 'decimal:2',
            'agreed_price' => 'decimal:2',
            'held' => 'boolean',
            'expires_at' => 'datetime',
            'closed_at' => 'datetime',
            'rounds' => 'integer',
        ];
    }

    /**
     * Chỉ lấy thương lượng còn mở và chưa quá hạn.
     *
     * Open and not past its deadline (the scheduler closes expired rows, this never waits for it).
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn('status', PriceOfferStatus::openValues())->where('expires_at', '>', now()->format('Y-m-d H:i:s.u'));
    }

    /**
     * Chỉ lấy thương lượng đang giữ hàng cho người mua.
     *
     * Units the seller has set aside for this buyer.
     */
    public function scopeHolding(Builder $query): Builder
    {
        return $query->live()->where('held', true);
    }

    /** Thương lượng còn mở và chưa quá hạn hay không. */
    public function isLive(): bool
    {
        return $this->status->open() && $this->expires_at->isFuture();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id')->withTrashed();
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }
}
