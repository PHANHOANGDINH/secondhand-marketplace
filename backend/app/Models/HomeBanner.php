<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Banner ảnh ở trang chủ, hiện trong khoảng thời gian đã đặt. */
class HomeBanner extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['title', 'image_path', 'link', 'starts_at', 'ends_at', 'sort_order', 'is_active', 'updated_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    /** Đường dẫn công khai của ảnh. */
    public function imageUrl(): string
    {
        return Storage::disk('public')->url($this->image_path);
    }
}
