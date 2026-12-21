<?php

namespace App\Services;

use App\Models\AdminAuditEvent;
use App\Models\User;

class AdminAuditLogger
{
    public function record(
        User $actor,
        string $action,
        ?string $workbookId = null,
        ?string $fieldName = null,
        int $changeCount = 0,
        ?User $subject = null,
    ): void {
        AdminAuditEvent::query()->create([
            'actor_user_id' => $actor->getKey(),
            'actor_name' => $actor->name,
            'subject_user_id' => $subject?->getKey(),
            'subject_name' => $subject?->name,
            'workbook_id' => $workbookId,
            'action' => $action,
            'field_name' => $fieldName,
            'change_count' => $changeCount,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    public function recordGroupedChanges(User $actor, string $workbookId, array $entries, string $action): void
    {
        $fieldCounts = [];

        foreach ($entries as $entry) {
            $fieldName = trim((string) ($entry['column_name'] ?? 'Workbook'));
            $fieldName = $fieldName !== '' ? $fieldName : 'Workbook';
            $fieldCounts[$fieldName] = ($fieldCounts[$fieldName] ?? 0) + 1;
        }

        foreach ($fieldCounts as $fieldName => $changeCount) {
            $this->record($actor, $action, $workbookId, $fieldName, $changeCount);
        }
    }
}
