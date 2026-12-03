<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Lượt xem sản phẩm, dùng để gợi ý. */
class ProductView extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['user_id', 'product_id', 'viewed_at'];

    protected function casts(): array
    {
        return ['viewed_at' => 'datetime'];
    }
}
