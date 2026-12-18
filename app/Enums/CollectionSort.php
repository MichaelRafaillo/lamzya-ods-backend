<?php

declare(strict_types=1);

namespace App\Enums;

enum CollectionSort: string
{
    case Manual = 'manual';
    case TitleAsc = 'title_asc';
    case TitleDesc = 'title_desc';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';
    case Newest = 'newest';
}
