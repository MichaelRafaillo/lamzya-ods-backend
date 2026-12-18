<?php

declare(strict_types=1);

namespace App\Enums;

enum CollectionRuleOperator: string
{
    case Equals = 'equals';
    case NotEquals = 'not_equals';
    case Contains = 'contains';
    case StartsWith = 'starts_with';
    case GreaterThan = 'greater_than';
    case LessThan = 'less_than';
}
