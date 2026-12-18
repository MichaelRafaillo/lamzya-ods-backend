<?php

declare(strict_types=1);

namespace App\Enums;

enum DiscountAppliesTo: string
{
    case All = 'all';
    case SpecificCollections = 'specific_collections';
    case SpecificProducts = 'specific_products';

    public function label(): string
    {
        return match ($this) {
            self::All => 'All products',
            self::SpecificCollections => 'Specific collections',
            self::SpecificProducts => 'Specific products',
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
