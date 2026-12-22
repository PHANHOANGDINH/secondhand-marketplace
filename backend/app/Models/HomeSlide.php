<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Một slide của dải chạy trang chủ: dòng nhỏ, tiêu đề, mô tả, tối đa 3 ô nhỏ, nút và đường dẫn, có hạn hiển thị.
 *
 * Icons are names the site draws (AppIcon.vue); tone is the slide's colour.
 */
class HomeSlide extends Model
{
    public const ICONS = ['upload', 'gavel', 'shield', 'image', 'tag', 'bolt', 'clock', 'wallet', 'cart', 'flag', 'truck', 'gift', 'ticket',
        'star', 'heart', 'store', 'message', 'bell', 'chart', 'search', 'check', 'send', 'user', 'users', 'box', 'home', 'pin', 'receipt'];

    public const TONES = ['band', 'auction', 'primary'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['eyebrow', 'title', 'text', 'icon', 'tone', 'points', 'cta', 'link', 'sort_order', 'starts_at', 'ends_at', 'is_active', 'updated_by'];

    protected function casts(): array
    {
        return ['points' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }
}
