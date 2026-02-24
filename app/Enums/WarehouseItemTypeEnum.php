<?php

namespace App\Enums;

enum WarehouseItemTypeEnum: string
{
    case IT_EQUIPMENT = 'it_equipment';
    case ELECTRICAL_EQUIPMENT = 'electrical_equipment';
    case CLASSROOM_EQUIPMENT = 'classroom_equipment';
    case LABORATORY_EQUIPMENT = 'laboratory_equipment';
    case FURNITURE = 'furniture';
    case OFFICE_EQUIPMENT = 'office_equipment';
    case NETWORKING_EQUIPMENT = 'networking_equipment';
    case OTHERS = 'others';

    public function label(): string
    {
        return __("trans.warehouses.item_types.{$this->value}");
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