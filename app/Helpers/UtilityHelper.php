<?php

namespace App\Helpers;

use App\Models\User;
use App\Models\Staff;
use App\Models\School;
use App\Enums\RoleEnum;
use App\Models\Student;
use App\Enums\RoleTypeEnum;
use App\Enums\SchoolTypeEnum;
use Illuminate\Support\Facades\Auth;

class UtilityHelper
{

    public static function isStudent(User $user): bool
    {
        $isStudent = $user?->role?->type === RoleTypeEnum::STUDENT->value;

        return $isStudent;
    }

    public const SUPER_ADMIN_ROLE = 'super_admin';

    public static function isSuperAdmin(User $user): bool
    {
        return $user?->role?->name === self::SUPER_ADMIN_ROLE;
    }

    /**
     * IDs of the schools the user belongs to (student: own school; staff: assigned schools).
     *
     * @return int[]
     */
    public static function getUserSchoolIds(User $user): array
    {
        [$isStudent, , $schoolId] = self::getSchoolAndDepartmentFilter($user);

        if ($isStudent) {
            return $schoolId ? [(int) $schoolId] : [];
        }

        return array_map('intval', $schoolId ?? []);
    }

    public static function isTeacher(User $user): bool
    {
        $isTeacher = $user?->role?->type === RoleTypeEnum::TEACHER->value;

        return $isTeacher;
    }

    public static function isBolognaStudent(Student $student): bool
    {
        $schoolId = $student?->school_id;
        $schoolTypeId = School::where('id', $schoolId)->value('school_type_id');
        $isBolognaStudent = $schoolTypeId === SchoolTypeEnum::BOLOGNA->value;

        return $isBolognaStudent;
    }

    public static function isBolognaStaff(Staff $staff): bool
    {
        $schoolIds = $staff?->schools->pluck('id')->toArray();
        $schoolTypeIds = School::whereIn('id', $schoolIds)->pluck('school_type_id')->toArray();
        $isBolognaStaff = in_array(SchoolTypeEnum::BOLOGNA->value, $schoolTypeIds);

        return $isBolognaStaff;
    }

    public static function getSchoolAndDepartmentFilter(User $user): array
    {
        $isStudent = self::isStudent($user);

        if ($isStudent) {
            $departmentId = $user->student?->department_id;
            $schoolId = $user->student?->school_id;
        } else {
            $departmentId = $user->staff?->departments()->pluck('departments.id')->toArray();
            $schoolId = $user->staff?->schools()->pluck('schools.id')->toArray();
        }

        return [$isStudent, $departmentId, $schoolId];
    }

    public static function getDepartmentAndSchoolId(User $user): array
    {
        [$isStudent, $departmentId, $schoolId] = self::getSchoolAndDepartmentFilter($user);

        if ($isStudent) {
            $selectedDepartmentId = $departmentId;
            $selectedSchoolId = $schoolId;
        } else {
            $selectedDepartmentId = $departmentId[0] ?? null;
            $selectedSchoolId = $schoolId[0] ?? null;
        }

        return [$selectedDepartmentId, $selectedSchoolId];
    }

    public static function getModelFromTable(string $table): ?string
    {
        return match ($table) {
            'homeworks' => \App\Models\Homework::class,
            'activities' => \App\Models\Activity::class,
            'timetables' => \App\Models\Timetable::class,
            'discounts' => \App\Models\Discount::class,
            'expenses' => \App\Models\Expense::class,
            'profit_fee_transactions' => \App\Models\ProfitFeeTransaction::class,
            'staff_attendances' => \App\Models\StaffAttendance::class,
            //default => throw new \Exception("Model not defined for table: {$table}"),
            default => null,
        };
    }
}