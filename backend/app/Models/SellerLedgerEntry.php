<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Một dòng sổ công nợ giữa sàn và gian hàng (dữ liệu cũ: sàn không còn giữ hộ tiền, sổ không còn được ghi hay hiển thị).
 *
 * One movement between the platform and a shop. ORDER: a settled order; PAYMENT: money transferred to the shop (−);
 * DEPOSIT: the former deposit given back (+). The commission columns hold history only (selling is free).
 */
class SellerLedgerEntry extends Model
{
    public const ORDER = 'ORDER';

    public const PAYMENT = 'PAYMENT';

    public const DEPOSIT = 'DEPOSIT';

    protected $fillable = ['shop_id', 'type', 'shop_order_id', 'payment_method', 'gross', 'refunds', 'platform_subsidy', 'commission_rate', 'commission', 'fee_withheld', 'amount', 'reference', 'note', 'created_by'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['gross' => 'decimal:2', 'refunds' => 'decimal:2', 'platform_subsidy' => 'decimal:2', 'commission_rate' => 'decimal:4', 'commission' => 'decimal:2', 'fee_withheld' => 'boolean', 'amount' => 'decimal:2'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class)->withTrashed();
    }

    public function shopOrder(): BelongsTo
    {
        return $this->belongsTo(ShopOrder::class);
    }
}
