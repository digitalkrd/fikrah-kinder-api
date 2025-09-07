<?php

namespace App\Enums;

enum LeaveRequestCategoryEnum: string
{
    case ANNUAL = 'annual';
    case SICK = 'sick';
    case EXAM = 'exam';
    case PERSONAL = 'personal';
    case EMERGENCY = 'emergency';
    case OTHER = 'other';

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return __("trans.leave_request_category.{$this->value}");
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
