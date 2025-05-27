<?php

namespace App\Services;

use App\Models\ActionLog;

class ActionLogService
{
    /**
     * Log an action.
     *
     * @param array $oldData
     * @param array $newData
     * @param string $action
     * @param int|null $studentId
     * @param int|null $userId
     * @param string|null $note
     * @return ActionLog
     */
    public function log(array $oldData, array $newData, string $action, ?int $studentId = null, ?int $userId = null, ?string $note = null)
    {
        return ActionLog::create([
            'old_data'   => $oldData,
            'new_data'   => $newData,
            'action'     => $action,
            'student_id' => $studentId,
            'user_id'    => $userId,
            'note'       => $note,
            'added_by'   => $userId,
        ]);
    }
}
