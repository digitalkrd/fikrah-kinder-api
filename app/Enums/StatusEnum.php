<?php

namespace App\Enums;

enum StatusEnum: int
{
    case ACTIVE = 1;
    case INACTIVE = 2;
    case PRESENT = 3;
    case ABSENT = 4;
    case FINAL = 5;
    case PENDING = 6;
    case APPROVED = 7;
    case REJECTED = 8;
    case SUSPENDED = 9;
    case TRANSFERED = 10;
    case GRADUATED = 11;
    case BROKEN = 12;
    case WORKING = 13;
    case MAINTENANCE = 14;

     /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return __("trans.statuses." . strtolower($this->name));
    }

    /**
     * Get the enum case from its integer value.
     */
    public static function fromValue(int $value): ?self
    {
        return self::tryFrom($value);
    }

    /**
     * Get the enum case name (e.g., 'PRESENT') from a value.
     */
    public static function nameByValue(int $value): ?string
    {
        return self::tryFrom($value)?->name;
    }
}


 
