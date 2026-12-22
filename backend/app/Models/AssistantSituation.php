<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tình huống Passi nói do quản trị viên tạo.
 *
 * On which page (PAGES), after how many seconds there, to whom (AUDIENCES) and between which dates. Its lines are
 * assistant_templates rows "custom_{id}" and "custom_{id}#n"; one of the lines that are on is said, at most once a visit.
 */
class AssistantSituation extends Model
{
    public const PAGES = ['ANY', 'HOME', 'PRODUCTS', 'PRODUCT', 'AUCTIONS', 'CART'];

    public const AUDIENCES = ['ALL', 'USERS', 'GUESTS'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['name', 'page', 'delay_seconds', 'audience', 'starts_at', 'ends_at', 'is_active', 'updated_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean', 'delay_seconds' => 'integer'];
    }

    /** Mã bộ câu của tình huống. */
    public function code(): string
    {
        return 'custom_'.$this->id;
    }

    /** Đang trong thời gian hiển thị và đang bật. */
    public function running(): bool
    {
        return $this->is_active && ($this->starts_at === null || $this->starts_at->lte(now())) && ($this->ends_at === null || $this->ends_at->gt(now()));
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AssistantTemplate::class);
    }
}
