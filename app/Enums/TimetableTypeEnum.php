<?php

namespace App\Enums;

enum TimetableTypeEnum: string
{
    case STUDENT = 'student';
    case TEACHER = 'teacher';
    case EXAM = 'exam';

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return __("trans.timetable_types.{$this->value}");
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

    public static function filteredValues(bool $isStudent, bool $isTeacher): array
    {
        return collect(self::cases())
            ->filter(function ($case) use ($isStudent, $isTeacher) {
                if ($isStudent) {
                    return in_array($case, [self::STUDENT, self::EXAM]);
                }
                if ($isTeacher) {
                    return in_array($case, [self::TEACHER, self::EXAM]);
                }
                return true;
            })
            ->map(fn($case) => [
                'id' => $case->value,
                'name' => $case->label(),
            ])
            ->values()
            ->all();
    }
}
