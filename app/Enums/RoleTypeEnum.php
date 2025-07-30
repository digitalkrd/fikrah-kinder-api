<?php

namespace App\Enums;

enum RoleTypeEnum: string
{
    case STUDENT = 'student';
    case STAFF = 'staff';
    case TEACHER = 'teacher';

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
       return __("trans.role_types.{$this->value}");
    }

    /**
     * Get all enum values as an array of strings.
     *
     * @return string[]
     */
    public static function values(): array
    {
        return array_map(
            fn(self $case) => [
                'id' => $case->value,
                'name' => $case->label(),
            ],
            self::cases()
        );
    }
}
