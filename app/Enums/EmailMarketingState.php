<?php

declare(strict_types=1);

namespace App\Enums;

enum EmailMarketingState: string
{
    case Subscribed = 'subscribed';
    case NotSubscribed = 'not_subscribed';
    case Unsubscribed = 'unsubscribed';
    case Pending = 'pending';
    case Invalid = 'invalid';
    case Redacted = 'redacted';

    public function label(): string
    {
        return match ($this) {
            self::Subscribed => 'Subscribed',
            self::NotSubscribed => 'Not subscribed',
            self::Unsubscribed => 'Unsubscribed',
            self::Pending => 'Pending',
            self::Invalid => 'Invalid',
            self::Redacted => 'Redacted',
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
