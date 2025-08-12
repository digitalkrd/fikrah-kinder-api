<?php

namespace App\Enums;

enum FeedbackQuestionTypeEnum: string
{
    case STUDENT = 'student';
    case STAFF = 'staff';

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return strtolower($this->name);
    }
}
