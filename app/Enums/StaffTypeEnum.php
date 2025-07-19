<?php

namespace App\Enums;

enum StaffTypeEnum: string
{
    case TEACHER = 'teacher';
    case ACCOUNTANT = 'accountant';
    case HR = 'hr';
    case ADMIN = 'admin';
    case SUPPORT = 'support';
    case MANAGEMENT = 'management';

     /**
     * Get all enum values as an array of strings.
     *
     * @return string[]
     */
    public static function values(): array
    {
        return array_map(fn(self $case) => $case->value, self::cases());
    }
}
