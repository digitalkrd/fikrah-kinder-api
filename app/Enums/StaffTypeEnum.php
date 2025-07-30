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
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return __("trans.staff_types.{$this->value}");
    }

    /**
     * Get all enum values as an array of strings.
     *
     * @return string[]
     */
    public static function arrayList(): array
    {
        return array_map(fn(self $case) => $case->value, self::cases());
    }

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
