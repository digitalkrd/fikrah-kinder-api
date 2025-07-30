<?php

namespace App\Enums;

enum CertificateEnum: string
{
    case DIPLOMA = 'diploma';
    case BACHELOR = 'bachelor';
    case MASTER = 'master';
    case PHD = 'phd';

    /**
     * Returns a human-readable label.
     */
    public function label(): string
    {
        return __("trans.certificates.{$this->value}");
    }

    /**
     * Get all enum values as an array of strings.
     *
     * @return string[]
     */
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
