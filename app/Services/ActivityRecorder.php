<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;

class ActivityRecorder
{
    /** @param list<string> $changedFields */
    public function record(string $action, ?Model $subject, ?int $actorId, array $changedFields = []): void
    {
        ActivityLog::on($subject?->getConnectionName())->create([
            'actor_id' => $actorId,
            'actor_id_at_event' => $actorId,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'changed_fields' => $changedFields,
        ]);
    }
}
