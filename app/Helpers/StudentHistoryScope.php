<?php

namespace App\Helpers;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class StudentHistoryScope
{
    public static function apply(Builder $query, User $user, string $contextRelation = 'academicContext'): Builder
    {
        [$isStudent, $departmentIds, $schoolIds] = UtilityHelper::getSchoolAndDepartmentFilter($user);

        if ($isStudent) {
            // A move must not hide this student's own history or expose classmates' records.
            $query->where('student_id', $user->student?->id ?? 0);
        }

        return $query->whereHas($contextRelation, function ($context) use ($isStudent, $departmentIds, $schoolIds) {
            $context->whereIn('school_id', (array) $schoolIds);
            if (! $isStudent) {
                $context->whereIn('department_id', (array) $departmentIds);
            }
        });
    }
}
