<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Str;

/** Ghi nhật ký thao tác (ai làm gì, từ trạng thái nào sang trạng thái nào, lý do). */
class AuditService
{
    /**
     * Ghi một dòng nhật ký.
     *
     * `$actor` null: done by the system (a scheduled job), not by a person.
     */
    public function record(?User $actor, string $entity, int $id, string $action, ?string $from, ?string $to, ?string $reason): void
    {
        AuditLog::create(['actor_id' => $actor?->id, 'entity_type' => $entity, 'entity_id' => $id, 'action' => $action,
            'from_status' => $from, 'to_status' => $to, 'reason' => $reason, 'request_id' => (string) Str::uuid(), 'created_at' => now()]);
    }
}
