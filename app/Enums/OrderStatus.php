<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderStatus: string
{
    case New = 'new';
    case OnHold = 'on_hold';
    case NoAnswer = 'no_answer';
    case CancelledOnConfirmation = 'cancelled_on_confirmation';
    case Confirmed = 'confirmed';
    case Packaged = 'packaged';
    case Fulfilled = 'fulfilled';
    case Paid = 'paid';
    case CancelledInDelivery = 'cancelled_in_delivery';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::OnHold => 'On Hold',
            self::NoAnswer => 'No Answer',
            self::CancelledOnConfirmation => 'Cancelled on Confirmation',
            self::Confirmed => 'Confirmed',
            self::Packaged => 'Packaged',
            self::Fulfilled => 'Fulfilled',
            self::Paid => 'Paid',
            self::CancelledInDelivery => 'Cancelled in Delivery',
        };
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::New => [
                self::OnHold,
                self::NoAnswer,
                self::CancelledOnConfirmation,
                self::Confirmed,
            ],
            self::OnHold => [
                self::NoAnswer,
                self::Confirmed,
                self::CancelledOnConfirmation,
            ],
            self::NoAnswer => [
                self::OnHold,
                self::Confirmed,
                self::CancelledOnConfirmation,
            ],
            self::Confirmed => [
                self::Packaged,
                self::CancelledOnConfirmation,
            ],
            self::Packaged => [
                self::Fulfilled,
            ],
            self::Fulfilled => [
                self::Paid,
                self::CancelledInDelivery,
            ],
            self::Paid,
            self::CancelledOnConfirmation,
            self::CancelledInDelivery => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /**
     * Terminal statuses — order is finished and feedback can be recorded.
     */
    public function isClosed(): bool
    {
        return in_array($this, [
            self::Paid,
            self::CancelledOnConfirmation,
            self::CancelledInDelivery,
        ], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
