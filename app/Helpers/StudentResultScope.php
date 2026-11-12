<?php

namespace App\Helpers;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class StudentResultScope
{
    public static function filters(array $filters, User $user): array
    {
        [$isStudent, $departmentIds] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        if (! $isStudent && $departmentIds) {
            $filters['allowed_department_ids'] = (array) $departmentIds;
        }

        return $filters;
    }

    public static function apply(Builder $query, User $user, ?int $yearId = null): Builder
    {
        [$isStudent, $departmentIds, $schoolIds] = UtilityHelper::getSchoolAndDepartmentFilter($user);
        $schoolIds = (array) $schoolIds;
        $departmentIds = (array) $departmentIds;
        $query->whereIn('school_id', $schoolIds);

        if ($isStudent) {
            return $query->whereKey($user->student?->id ?? 0);
        }

        if ($departmentIds) {
            $query->where(function ($visible) use ($departmentIds, $schoolIds, $yearId) {
                $visible->where(function ($current) use ($departmentIds, $yearId) {
                    $current->whereIn('department_id', $departmentIds);
                    if ($yearId !== null) {
                        $current->whereHas('department', fn ($department) => $department->where('academic_year_id', $yearId));
                    }
                })->orWhereHas('classSubjects.academicContext', function ($context) use ($departmentIds, $schoolIds, $yearId) {
                    $context->whereIn('school_id', $schoolIds)->whereIn('department_id', $departmentIds);
                    AcademicYearScope::context($context, $yearId);
                });
            });
        }

        return $query;
    }
}
