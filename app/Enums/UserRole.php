<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Administrator = 'administrator';
    case Moderator = 'moderator';
    case InventoryUser = 'inventory_user';
    case Editor = 'editor';
    case Driver = 'driver';

    public function label(): string
    {
        return match ($this) {
            self::Administrator => 'Administrator',
            self::Moderator => 'Moderator',
            self::InventoryUser => 'Inventory User',
            self::Editor => 'Editor',
            self::Driver => 'Driver',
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
