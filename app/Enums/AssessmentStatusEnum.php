<?php

namespace App\Enums;

enum AssessmentStatusEnum: string
{
    case EXCELLENT = 'excellent';
    case VERY_GOOD = 'very_good';
    case GOOD = 'good';
    case SATISFACTORY = 'satisfactory';
    case NEEDS_IMPROVEMENT = 'needs_improvement';
    case UNSATISFACTORY = 'unsatisfactory';
    case PASSED = 'passed';
    case FAILED = 'failed';

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return __("trans.assessment_status.{$this->value}");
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
