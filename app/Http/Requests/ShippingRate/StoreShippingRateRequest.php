<?php

declare(strict_types=1);

namespace App\Http\Requests\ShippingRate;

use App\Enums\OrderShipmentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShippingRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:80', 'unique:shipping_rates,code'],
            'territory_code' => ['sometimes', 'string', 'min:2', 'max:3'],
            'zone_codes' => ['nullable', 'array'],
            'zone_codes.*' => ['string', 'max:20'],
            'shipment_method' => ['required', 'string', Rule::in(OrderShipmentMethod::values())],
            'price' => ['required', 'numeric', 'min:0'],
            'free_shipping_threshold' => ['nullable', 'numeric', 'min:0'],
            'estimated_days_min' => ['nullable', 'integer', 'min:0', 'max:365'],
            'estimated_days_max' => ['nullable', 'integer', 'min:0', 'max:365'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
