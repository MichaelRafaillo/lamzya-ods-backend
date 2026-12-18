<?php

declare(strict_types=1);

namespace App\Enums;

enum CollectionRuleColumn: string
{
    case ProductTitle = 'product_title';
    case ProductPrice = 'product_price';
    case CompareAtPrice = 'compare_at_price';
    case InventoryStock = 'inventory_stock';
    case ProductStatus = 'product_status';

    /**
     * @return list<string>
     */
    public function operators(): array
    {
        return match ($this) {
            self::ProductTitle => ['equals', 'not_equals', 'contains', 'starts_with'],
            self::ProductPrice, self::CompareAtPrice, self::InventoryStock => ['equals', 'greater_than', 'less_than'],
            self::ProductStatus => ['equals', 'not_equals'],
        };
    }
}
