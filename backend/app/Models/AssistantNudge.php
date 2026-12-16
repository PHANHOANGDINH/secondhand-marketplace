<?php

namespace App\Models;

use App\Enums\AssistantNudgeType;
use Illuminate\Database\Eloquent\Model;

/** Một gợi ý chủ động của Passi cho một người dùng. */
class AssistantNudge extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['user_id', 'type', 'payload', 'dedupe_key', 'shown_at'];

    protected function casts(): array
    {
        return ['type' => AssistantNudgeType::class, 'payload' => 'array', 'shown_at' => 'datetime', 'clicked_at' => 'datetime', 'dismissed_at' => 'datetime'];
    }
}
