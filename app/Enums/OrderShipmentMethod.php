<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderShipmentMethod: string
{
    case InHouse = 'in_house';
    case Bosta = 'bosta';

    public function label(): string
    {
        return match ($this) {
            self::InHouse => 'In-house',
            self::Bosta => 'Bosta',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
