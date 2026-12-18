<?php

declare(strict_types=1);

namespace App\Enums;

enum DiscountClass: string
{
    case Product = 'product';
    case Order = 'order';
    case Shipping = 'shipping';
    case Bxgy = 'bxgy';

    public function label(): string
    {
        return match ($this) {
            self::Product => 'Amount off products',
            self::Order => 'Amount off order',
            self::Shipping => 'Free shipping',
            self::Bxgy => 'Buy X get Y',
        };
    }

    /**
     * Combination bucket used by the engine (BXGY counts as product-class).
     */
    public function combinationBucket(): string
    {
        return match ($this) {
            self::Product, self::Bxgy => 'product',
            self::Order => 'order',
            self::Shipping => 'shipping',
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
