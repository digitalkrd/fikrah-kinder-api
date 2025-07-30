<?php

namespace App\Enums;

enum NationalityEnum: string
{
    case IRAQ = 'iraq';
    case KURD = 'kurd';
    case SYRIA = 'syria';
    case ENGLISH = 'english';
    case IRAN = 'iran';
    case TURKISH = 'turk';

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return __("trans.nationalities.{$this->value}");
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
