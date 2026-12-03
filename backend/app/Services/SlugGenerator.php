<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Tạo đường dẫn thân thiện (slug) không trùng. */
class SlugGenerator
{
    /** Tạo slug từ tên, thêm số phía sau nếu đã tồn tại. */
    public function generate(Builder $query, string $name, int $maxLength): string
    {
        $base = substr(Str::slug($name) ?: 'item', 0, $maxLength - 12);
        $slug = $base;
        for ($suffix = 2; (clone $query)->where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
