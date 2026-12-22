<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Câu chữ của một bộ câu Passi (AssistantMessages). */
class AssistantTemplate extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['code', 'message', 'replies', 'updated_by'];

    protected function casts(): array
    {
        return ['replies' => 'array'];
    }
}
