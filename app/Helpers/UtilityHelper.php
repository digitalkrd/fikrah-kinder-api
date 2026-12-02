<?php

namespace App\Helpers;

use App\Models\User;
use App\Models\Staff;
use App\Models\School;
use App\Models\Department;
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
            [$departmentId, $schoolId] = self::staffScope($user);
        }

        return [$isStudent, $departmentId, $schoolId];
    }

    /** Placeholder id that matches no row: keeps "whereIn" filters closed. */
    public const NO_ACCESS = 0;

    /**
     * Departments and schools a staff member may see, as [departmentIds, schoolIds].
     *
     * Fails closed: controllers skip their filter when a list is empty, which used to
     * expose every school. A staff member without schools now gets [NO_ACCESS]; one with
     * schools but no departments gets the departments of their own schools.
     *
     * Pass $fallbackToSchoolDepartments = false only where the caller always filters by
     * school itself and treats "no departments" as "whole school" (the dashboard).
     *
     * @return array{0: int[], 1: int[]}
     */
    public static function staffScope(User $user, bool $fallbackToSchoolDepartments = true): array
    {
        $staff = $user->staff;
        $schoolIds = $staff ? $staff->schools()->pluck('schools.id')->map(fn ($id) => (int) $id)->all() : [];
        if ($schoolIds === []) {
            return [[self::NO_ACCESS], [self::NO_ACCESS]];
        }

        $departmentIds = $staff->departments()
            ->whereIn('departments.school_id', $schoolIds)
            ->pluck('departments.id')->map(fn ($id) => (int) $id)->all();
        if ($departmentIds === [] && ! $fallbackToSchoolDepartments) {
            return [[], $schoolIds];
        }
        if ($departmentIds === []) {
            $departmentIds = Department::whereIn('school_id', $schoolIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return [$departmentIds ?: [self::NO_ACCESS], $schoolIds];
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