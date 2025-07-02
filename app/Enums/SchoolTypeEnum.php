<?php

namespace App\Enums;

enum SchoolTypeEnum: int
{
    case BOLOGNA = 1;
    case SCHOOL = 2;

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return strtolower($this->name);
    }
}
