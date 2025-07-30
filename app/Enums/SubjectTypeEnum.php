<?php

namespace App\Enums;

enum SubjectTypeEnum: int
{
    case THEORY = 1;
    case PRACTICAL = 2;

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return __("trans.subject_types." . strtolower($this->name));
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
