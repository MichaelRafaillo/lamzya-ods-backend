<?php

declare(strict_types=1);

namespace App\Enums;

enum SalesChannelConnectionStatus: string
{
    case NotConnected = 'not_connected';
    case Connecting = 'connecting';
    case Connected = 'connected';
    case RequiresAttention = 'requires_attention';
    case AuthExpired = 'auth_expired';
    case SyncFailed = 'sync_failed';
    case Disconnected = 'disconnected';
    case RequiresConfiguration = 'requires_configuration';

    public function label(): string
    {
        return match ($this) {
            self::NotConnected => 'Not connected',
            self::Connecting => 'Connecting',
            self::Connected => 'Connected',
            self::RequiresAttention => 'Requires attention',
            self::AuthExpired => 'Authentication expired',
            self::SyncFailed => 'Synchronization failed',
            self::Disconnected => 'Disconnected',
            self::RequiresConfiguration => 'Requires configuration',
        };
    }
}
