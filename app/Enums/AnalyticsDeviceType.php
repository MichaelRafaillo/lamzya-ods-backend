<?php

declare(strict_types=1);

namespace App\Enums;

enum AnalyticsDeviceType: string
{
    case Mobile = 'mobile';
    case Tablet = 'tablet';
    case Desktop = 'desktop';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Mobile => 'Mobile',
            self::Tablet => 'Tablet',
            self::Desktop => 'Desktop',
            self::Unknown => 'Unknown',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function normalize(mixed $value): self
    {
        $raw = strtolower(trim((string) $value));

        return match ($raw) {
            'mobile' => self::Mobile,
            'tablet' => self::Tablet,
            'desktop' => self::Desktop,
            default => self::Unknown,
        };
    }
}
