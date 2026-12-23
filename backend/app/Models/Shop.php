<?php

namespace App\Models;

use App\Enums\MallTier;
use App\Enums\ServicePackageType;
use App\Enums\ShopSanctionType;
use App\Enums\ShopStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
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

    /** Đường dẫn công khai của ảnh bìa (Cửa hàng Pro). */
    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    protected function casts(): array
    {
        return [
            'status' => ShopStatus::class,
            'trusted_at' => 'datetime',
            'closed_at' => 'datetime',
            'sanction_hidden_at' => 'datetime',
        ];
    }

    /**
     * Gian hàng đang bị hạ hạng trong gợi ý và lời mời của trợ lý.
     *
     * A "Giảm đề xuất" sanction in force. Shops here are ranked after the others in suggestions, never left out, and
     * Passi does not offer them.
     */
    public function scopeDemoted(Builder $query): Builder
    {
        return $query->whereIn('id', ShopSanction::inForce()->where('type', ShopSanctionType::DEMOTE->value)->select('shop_id'));
    }

    public function sanctions(): HasMany
    {
        return $this->hasMany(ShopSanction::class);
    }

    /** Gói gian hàng Mall đang chạy (mọi hạng). */
    public function proBoosts(): HasMany
    {
        return $this->hasMany(ListingBoost::class)->where('listing_boosts.type', ServicePackageType::PRO_SHOP->value)->running();
    }

    /**
     * Thêm cột mall_rank: hạng Mall cao nhất đang chạy (0: không phải Mall), đọc bằng mallTier().
     */
    public function scopeWithMallRank(Builder $query): Builder
    {
        return $query->addSelect(['mall_rank' => ListingBoost::query()->selectRaw('COALESCE(MAX('.MallTier::rankSql('listing_boosts.mall_tier').'), 0)')
            ->running()->where('listing_boosts.type', ServicePackageType::PRO_SHOP->value)->whereColumn('listing_boosts.shop_id', 'shops.id')]);
    }

    /** Hạng Mall cao nhất đang chạy; null khi gian hàng không phải Mall. */
    public function mallTier(): ?MallTier
    {
        if (array_key_exists('mall_rank', $this->getAttributes())) {
            return MallTier::fromRank($this->getAttributes()['mall_rank']);
        }

        return MallTier::fromRank(ListingBoost::running()->where('listing_boosts.type', ServicePackageType::PRO_SHOP->value)->where('listing_boosts.shop_id', $this->id)
            ->max(DB::raw(MallTier::rankSql('listing_boosts.mall_tier'))));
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
