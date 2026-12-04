<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderFeedbackStatus: string
{
    case Positive = 'positive';
    case Negative = 'negative';
    case NoAnswer = 'no_answer';

    public function label(): string
    {
        return match ($this) {
            self::Positive => 'Positive',
            self::Negative => 'Negative',
            self::NoAnswer => 'No answer',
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
