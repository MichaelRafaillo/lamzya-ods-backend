<?php

declare(strict_types=1);

namespace App\Enums;

enum CheckoutEmailStatus: string
{
    case NotSent = 'not_sent';
    case Sent = 'sent';
    case NotConfigured = 'not_configured';

    public function label(): string
    {
        return match ($this) {
            self::NotSent => 'Email not sent',
            self::Sent => 'Email sent',
            self::NotConfigured => 'Email not configured',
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
