<?php

declare(strict_types=1);

namespace App\Http\Requests\Order;

use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Order $order */
        $order = $this->route('order');

        return $this->user()?->can('update', $order) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isConfirm = $this->input('status') === OrderStatus::Confirmed->value;
        $isFulfill = $this->input('status') === OrderStatus::Fulfilled->value;
        $isPaid = $this->input('status') === OrderStatus::Paid->value;

        return [
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'note' => ['nullable', 'string', 'max:1000'],
            'packaging_note' => ['nullable', 'string'],
            'shipment_note' => ['nullable', 'string'],
            'delivery_date' => [
                Rule::requiredIf(fn () => $isConfirm || $isFulfill),
                'nullable',
                'date',
            ],
            'shipment_method' => [
                Rule::requiredIf(fn () => $isFulfill),
                'nullable',
                Rule::enum(OrderShipmentMethod::class),
            ],
            'driver_user_id' => [
                Rule::requiredIf(
                    fn () => ($isFulfill || ($isConfirm && filled($this->input('shipment_method'))))
                        && $this->input('shipment_method') === OrderShipmentMethod::InHouse->value
                ),
                'nullable',
                'integer',
                'exists:users,id',
            ],
            'bosta_delivery_id' => ['nullable', 'string', 'max:255'],
            'bosta_tracking_number' => ['nullable', 'string', 'max:255'],
            'payment_method' => [
                Rule::requiredIf(fn () => $isPaid),
                'nullable',
                Rule::enum(OrderPaymentMethod::class),
            ],
            'bosta_cod_collected' => [
                Rule::requiredIf(
                    fn () => $isPaid && $this->input('payment_method') === OrderPaymentMethod::BostaCod->value
                ),
                'nullable',
                'boolean',
            ],
        ];
    }
}
