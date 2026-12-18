<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderPaymentMethod: string
{
    case Prepaid = 'prepaid';
    case BostaCod = 'bosta_cod';
    case Cash = 'cash';
    case Visa = 'visa';
    case Instapay = 'instapay';

    public function label(): string
    {
        return match ($this) {
            self::Prepaid => 'Prepaid',
            self::BostaCod => 'Bosta COD',
            self::Cash => 'Cash',
            self::Visa => 'Visa',
            self::Instapay => 'Instapay',
        };
    }

    public function marksPaidByDefault(): bool
    {
        return $this === self::Prepaid;
    }

    /**
     * Payment options allowed for a shipment method.
     * Prepaid is always allowed (e.g. prepaid online, delivered via Bosta).
     *
     * @return list<self>
     */
    public static function forShipment(?OrderShipmentMethod $shipment): array
    {
        $methods = [self::Prepaid];

        if ($shipment === OrderShipmentMethod::Bosta) {
            $methods[] = self::BostaCod;
        }

        if ($shipment === OrderShipmentMethod::InHouse) {
            $methods = array_merge($methods, [self::Cash, self::Visa, self::Instapay]);
        }

        return $methods;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
