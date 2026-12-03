<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Địa chỉ giao hàng của người dùng. */
class Address extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'recipient_name', 'phone', 'address_line', 'address_detail', 'ward', 'district', 'province', 'country_code', 'is_default'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
