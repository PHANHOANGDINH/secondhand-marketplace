<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Dòng thông báo trên đầu mọi trang, có hạn hiển thị. Chỉ một dòng hiện: mức ưu tiên cao hơn trước, cùng mức thì mới nhất. */
class SiteAnnouncement extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $attributes = ['priority' => 0];

    protected $fillable = ['message', 'link', 'priority', 'starts_at', 'ends_at', 'is_active', 'updated_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean', 'priority' => 'integer'];
    }
}
