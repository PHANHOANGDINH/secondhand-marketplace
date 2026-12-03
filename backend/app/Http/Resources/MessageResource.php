<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Dữ liệu tin nhắn. */
class MessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'sender_id' => (string) $this->sender_id,
            'body' => $this->body,
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn ($file): array => [
                'id' => (string) $file->id, 'kind' => $file->kind, 'mime_type' => $file->mime_type, 'size' => $file->size,
                'url' => url('/api/v1/conversations/'.$this->conversation_id.'/attachments/'.$file->id),
            ])->all(), []),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
