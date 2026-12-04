<?php

declare(strict_types=1);

namespace App\Enums;

enum AppLogType: string
{
    case Info = 'info';
    case Warning = 'warning';
    case Error = 'error';
    case Comment = 'comment';

    public function label(): string
    {
        return match ($this) {
            self::Info => 'Info',
            self::Warning => 'Warning',
            self::Error => 'Error',
            self::Comment => 'Comment',
        };
    }

    public function isVisibleToUsers(): bool
    {
        return $this !== self::Error;
    }
}
