<?php

namespace App\Enums;

enum WarehouseCategoryEnum: string
{
    case COMPUTER = 'computer';
    case BOARD = 'board';
    case PROJECTOR = 'projector';
    case PRINTER = 'printer';
    case ROUTER = 'router';
    case CABLE = 'cable';
    case ELECTRICAL_ITEM = 'electrical_item';
    case FURNITURE_ITEM = 'furniture_item';
    case OTHERS = 'others';

    public function label(): string
    {
        return __("trans.warehouses.category.{$this->value}");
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

    public static function keys(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get the enum case from its value and return it as an object.
     *
     * @param  int  $value
     * @return array
     */
    public static function fromValue(string $value): array
    {
        $case = self::from($value);
        return [
            'id' => $case->value,
            'name' => $case->label(),
        ];
    }
}