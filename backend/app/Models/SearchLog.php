<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Từ khóa đã tìm, dùng để gợi ý. */
class SearchLog extends Model
{
    public const UPDATED_AT = null;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['user_id', 'query'];
}
