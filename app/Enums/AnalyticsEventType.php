<?php

declare(strict_types=1);

namespace App\Enums;

enum AnalyticsEventType: string
{
    case PageView = 'page_view';
    case ProductView = 'product_view';
    case AddToCart = 'add_to_cart';
    case BeginCheckout = 'begin_checkout';
    case Purchase = 'purchase';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
