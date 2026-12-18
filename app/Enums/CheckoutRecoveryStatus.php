<?php

declare(strict_types=1);

namespace App\Enums;

enum CheckoutRecoveryStatus: string
{
    case NotRecovered = 'not_recovered';
    case Recovered = 'recovered';

    public function label(): string
    {
        return match ($this) {
            self::NotRecovered => 'Not recovered',
            self::Recovered => 'Recovered',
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
