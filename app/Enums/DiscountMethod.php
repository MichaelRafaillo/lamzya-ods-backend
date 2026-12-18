<?php

declare(strict_types=1);

namespace App\Enums;

enum DiscountMethod: string
{
    case Code = 'code';
    case Automatic = 'automatic';

    public function label(): string
    {
        return match ($this) {
            self::Code => 'Code',
            self::Automatic => 'Automatic',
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
