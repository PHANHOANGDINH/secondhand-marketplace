<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Trang thông tin (giới thiệu, quy chế, bảo mật, trợ giúp, an toàn, liên hệ). */
class ContentPage extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['slug', 'title', 'body', 'is_published', 'updated_by'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ContentPageRevision::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }
}
