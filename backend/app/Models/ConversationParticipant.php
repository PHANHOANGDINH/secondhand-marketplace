<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Người tham gia hội thoại và vị trí đã đọc. */
class ConversationParticipant extends Model
{
    protected $guarded = ['id', 'conversation_id', 'user_id', 'last_read_message_id'];

    protected function casts(): array
    {
        return ['last_read_message_id' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
