<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Câu hỏi thường gặp (trang Trợ giúp). */
class FaqItem extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['group_name', 'question', 'answer', 'sort_order', 'is_active', 'updated_by'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }
}
