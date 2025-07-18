<?php

namespace App\Helpers;

use App\Models\User;
use App\Models\Staff;
use App\Models\School;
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
}