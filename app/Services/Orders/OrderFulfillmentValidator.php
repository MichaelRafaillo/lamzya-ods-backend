<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class OrderFulfillmentValidator
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function normalizePaymentState(
        array $attributes,
        ?Order $order = null,
        bool $forcePaid = false,
    ): array {
        $methodValue = array_key_exists('payment_method', $attributes)
            ? $attributes['payment_method']
            : $order?->payment_method?->value;

        $payment = filled($methodValue)
            ? OrderPaymentMethod::tryFrom((string) $methodValue)
            : null;

        $explicitIsPaid = array_key_exists('is_paid', $attributes)
            ? filter_var($attributes['is_paid'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : null;

        $codCollected = array_key_exists('bosta_cod_collected', $attributes)
            ? $attributes['bosta_cod_collected']
            : $order?->bosta_cod_collected;

        if ($payment !== OrderPaymentMethod::BostaCod && array_key_exists('payment_method', $attributes)) {
            $attributes['bosta_cod_collected'] = null;
            $codCollected = null;
        }

        if ($forcePaid) {
            $attributes['is_paid'] = true;

            return $attributes;
        }

        if ($payment?->marksPaidByDefault()) {
            if ($explicitIsPaid === false) {
                throw ValidationException::withMessages([
                    'is_paid' => ['Shopify prepaid orders are always marked as paid.'],
                ]);
            }
            $attributes['is_paid'] = true;
            $attributes['bosta_cod_collected'] = null;

            return $attributes;
        }

        $previousMethod = $order?->payment_method?->value;
        $methodChanged = array_key_exists('payment_method', $attributes)
            && (string) ($attributes['payment_method'] ?? '') !== (string) ($previousMethod ?? '');

        if ($payment === OrderPaymentMethod::BostaCod) {
            if ($codCollected === true || $codCollected === 1 || $codCollected === '1') {
                $attributes['is_paid'] = true;
            } elseif ($codCollected === false || $codCollected === 0 || $codCollected === '0') {
                $attributes['is_paid'] = false;
            } elseif ($explicitIsPaid !== null) {
                $attributes['is_paid'] = $explicitIsPaid;
            } elseif ($methodChanged) {
                $attributes['is_paid'] = false;
            }

            return $attributes;
        }

        if ($explicitIsPaid !== null) {
            $attributes['is_paid'] = $explicitIsPaid;
        } elseif ($methodChanged) {
            $attributes['is_paid'] = false;
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assertShipmentPaymentRules(array $data, ?OrderStatus $status = null): void
    {
        $shipmentValue = $data['shipment_method'] ?? null;
        $paymentValue = $data['payment_method'] ?? null;
        $shipment = filled($shipmentValue) ? OrderShipmentMethod::tryFrom((string) $shipmentValue) : null;
        $payment = filled($paymentValue) ? OrderPaymentMethod::tryFrom((string) $paymentValue) : null;

        if ($shipment === OrderShipmentMethod::InHouse) {
            $driverId = $data['driver_user_id'] ?? null;
            if (! blank($driverId)) {
                $driver = User::query()->find((int) $driverId);
                if (! $driver || $driver->role !== UserRole::Driver) {
                    throw ValidationException::withMessages([
                        'driver_user_id' => ['Selected user must have the driver role.'],
                    ]);
                }
            }
        }

        if ($payment !== null) {
            $allowed = OrderPaymentMethod::forShipment($shipment);
            if (! in_array($payment, $allowed, true)) {
                throw ValidationException::withMessages([
                    'payment_method' => ['Payment method is not valid for the selected shipment method.'],
                ]);
            }
        }

        if ($payment === OrderPaymentMethod::BostaCod && $shipment !== OrderShipmentMethod::Bosta) {
            throw ValidationException::withMessages([
                'payment_method' => ['Bosta COD requires Bosta shipment.'],
            ]);
        }

        if ($status === OrderStatus::Paid) {
            $this->assertPaidRequirementsFromData($data);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assertPaidRequirementsFromData(array $data): void
    {
        $paymentValue = $data['payment_method'] ?? null;
        if (blank($paymentValue)) {
            throw ValidationException::withMessages([
                'payment_method' => ['Payment method is required when marking an order as paid.'],
            ]);
        }

        $payment = OrderPaymentMethod::tryFrom((string) $paymentValue);
        $shipment = filled($data['shipment_method'] ?? null)
            ? OrderShipmentMethod::tryFrom((string) $data['shipment_method'])
            : null;

        if ($payment === null) {
            throw ValidationException::withMessages([
                'payment_method' => ['Invalid payment method.'],
            ]);
        }

        $allowed = OrderPaymentMethod::forShipment($shipment);
        if (! in_array($payment, $allowed, true)) {
            throw ValidationException::withMessages([
                'payment_method' => ['Payment method is not valid for the selected shipment method.'],
            ]);
        }

        if ($payment === OrderPaymentMethod::BostaCod && ! array_key_exists('bosta_cod_collected', $data)) {
            throw ValidationException::withMessages([
                'bosta_cod_collected' => ['Indicate whether Bosta COD was collected.'],
            ]);
        }

        if ($shipment === OrderShipmentMethod::InHouse && blank($data['driver_user_id'] ?? null)) {
            throw ValidationException::withMessages([
                'driver_user_id' => ['Driver is required for in-house paid orders.'],
            ]);
        }
    }
}
