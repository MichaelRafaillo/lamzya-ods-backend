<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderStockState: string
{
    case None = 'none';
    case Reserved = 'reserved';
    case Committed = 'committed';
    case Released = 'released';
    case Returned = 'returned';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
