<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Bật hoặc tắt một loại lời chào, lời mời của Passi. */
class AssistantSwitch extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['type', 'is_enabled', 'updated_by'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }
}
