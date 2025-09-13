<?php

namespace App\Enums;

enum AcademicKindEnum: int
{
    case KINDERGARTEN = 1;
    case SCHOOL = 2;
    case INSTITUTE = 3;
    case COLLEGE = 4;

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return __("trans.academic_kinds." . strtolower($this->name));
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

    /**
     * Get the enum case from its value and return it as an object.
     *
     * @param  int  $value
     * @return array
     */
    public static function fromValue(int $value): array
    {
        $case = self::from($value);
        return [
            'id' => $case->value,
            'name' => $case->label(),
        ];
    }
}
