<?php

namespace App\Models;

use App\Enums\ShopSanctionType;
use App\Enums\ShopStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/** Gian hàng. */
class Shop extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['owner_id', 'name', 'slug', 'description', 'province_code', 'logo_path', 'status', 'moderation_reason'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** Đường dẫn công khai của logo. */
    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    protected function casts(): array
    {
        return [
            'status' => ShopStatus::class,
            'fee_locked_at' => 'datetime',
            'fee_listing_blocked_at' => 'datetime',
            'fee_hidden_at' => 'datetime',
            'trusted_at' => 'datetime',
            'official_at' => 'datetime',
            'deposit_due_at' => 'datetime',
            'deposit_cod_blocked_at' => 'datetime',
            'fee_demoted_at' => 'datetime',
            'fee_cod_blocked_at' => 'datetime',
            'closed_at' => 'datetime',
            'deposit_refund_due_at' => 'datetime',
            'sanction_hidden_at' => 'datetime',
        ];
    }

    /** Có nhận đơn COD không: bị chặn khi thiếu ký quỹ quá hạn hoặc nợ phí tới bậc "chỉ ZaloPay". */
    public function codAvailable(): bool
    {
        return $this->deposit_cod_blocked_at === null && $this->fee_cod_blocked_at === null;
    }

    /**
     * Gian hàng đang bị hạ hạng trong gợi ý và lời mời của trợ lý.
     *
     * A fee overdue to the "lower visibility" step, or a "Giảm đề xuất" sanction in force. Shops here are ranked
     * after the others in suggestions, never left out, and Passi does not offer them.
     */
    public function scopeDemoted(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNotNull('fee_demoted_at')
            ->orWhereIn('id', ShopSanction::inForce()->where('type', ShopSanctionType::DEMOTE->value)->select('shop_id')));
    }

    public function sanctions(): HasMany
    {
        return $this->hasMany(ShopSanction::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Các voucher của gian hàng đang dùng được.
     *
     * Shop vouchers a buyer could use right now: active, within their dates and not used up.
     */
    public function activeVouchers(): HasMany
    {
        return $this->hasMany(Voucher::class)->where('scope', Voucher::SHOP)->where('status', Voucher::ACTIVE)->where('visibility', Voucher::PUBLIC)
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())
            ->where(fn ($query) => $query->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'));
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function shopOrders(): HasMany
    {
        return $this->hasMany(ShopOrder::class);
    }
}
