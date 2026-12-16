<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Sự kiện: Passi có gợi ý mới cho một người dùng (phát trên kênh riêng, chỉ sau khi giao dịch đã lưu). */
class AssistantNudgeCreated implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    public function __construct(public readonly int $recipientId, private readonly array $payload) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->recipientId)];
    }

    public function broadcastAs(): string
    {
        return 'AssistantNudgeCreated';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
