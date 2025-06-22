<?php

namespace App\Enums;

enum DiscountEnum: int
{
    case ZINDANYSYASE = 1;
    case SHAHIDANA = 2;
    case GENERAL = 3;

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return strtolower($this->name);
    }
}
