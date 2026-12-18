<?php

declare(strict_types=1);

namespace App\Enums;

enum DiscountCustomerEligibility: string
{
    case All = 'all';
    case SpecificSegments = 'specific_segments';

    public function label(): string
    {
        return match ($this) {
            self::All => 'All customers',
            self::SpecificSegments => 'Specific segments',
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
