<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Một lượt mua dịch vụ. `snapshot` giữ tên, giá, quyền lợi lúc mua. */
class ServicePurchase extends Model
{
    public const PENDING = 'PENDING';

    public const PAID = 'PAID';

    public const FAILED = 'FAILED';

    public const REFUNDED = 'REFUNDED';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['user_id', 'shop_id', 'service_package_id', 'product_id', 'amount', 'payment_id', 'status', 'snapshot'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'snapshot' => 'array'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(ServicePayment::class, 'payment_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }

    public function refund(): HasOne
    {
        return $this->hasOne(ServiceRefund::class);
    }

    /** Lượt mở phiên đấu giá của lượt mua gói loại AUCTION. */
    public function credit(): HasOne
    {
        return $this->hasOne(AuctionCredit::class);
    }

    public function boost(): HasOne
    {
        return $this->hasOne(ListingBoost::class);
    }
}
