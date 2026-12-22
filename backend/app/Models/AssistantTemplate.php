<?php

namespace App\Models;

use App\Services\AssistantMessages;
use Illuminate\Database\Eloquent\Model;

/**
 * Một câu của Passi (AssistantMessages).
 *
 * "greet_new" is the first line of a situation, "greet_new#2" one an administrator added, "custom_5" the first line of a
 * situation an administrator created. replies_custom: the quick replies were saved whole (what they do included).
 */
class AssistantTemplate extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['code', 'assistant_situation_id', 'message', 'replies', 'is_enabled', 'replies_custom', 'updated_by'];

    protected function casts(): array
    {
        return ['replies' => 'array', 'is_enabled' => 'boolean', 'replies_custom' => 'boolean'];
    }

    /** Câu do quản trị viên thêm (xóa được). */
    public function added(): bool
    {
        return str_contains($this->code, '#');
    }

    /** Mã bộ câu chứa câu này: "greet_new#2" thuộc "greet_new". */
    public function set(): string
    {
        return AssistantMessages::set($this->code);
    }
}
