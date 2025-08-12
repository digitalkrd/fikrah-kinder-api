<?php

namespace App\Enums;

enum FeedbackAnswerEnum: int
{
    case ALOT = 1;
    case DISAGREE = 2;
    case SATISFACTORY = 3;
    case AGREE = 4;
    case VERYSATISFIED = 5;

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return __("trans.feedback_answer." . strtolower($this->name));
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

    public function getFormattedValue(): array
    {
        return [
            'id' => $this->value,
            'name' => $this->label(),
        ];
    }
}