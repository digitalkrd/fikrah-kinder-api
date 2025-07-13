<?php

namespace App\Helpers;

use App\Models\User;
use App\Enums\RoleTypeEnum;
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
}
