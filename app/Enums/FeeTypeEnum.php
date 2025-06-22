<?php

namespace App\Enums;

enum FeeTypeEnum: int
{
    case CLOTHING = 1;
    case STUDENTIDENTITY = 2;
    case FOOD = 3;
    case BOOK = 4;
    case STUDYFEE = 5;
    case INSTALLMENT = 6;

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return strtolower($this->name);
    }

    public static function labelByValue(int $value): string
    {
        return match ($value) {
            self::CLOTHING->value => 'Clothing Fee',
            self::STUDENTIDENTITY->value => 'Student Identity Fee',
            self::FOOD->value => 'Food Fee',
            self::BOOK->value => 'Book Fee',
            self::STUDYFEE->value => 'Study Fee',
            self::INSTALLMENT->value => 'Installment Fee',
            default => 'Unknown Fee',
        };
    }
}
