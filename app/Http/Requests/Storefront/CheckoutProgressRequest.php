<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutProgressRequest extends FormRequest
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
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'customer_note' => ['nullable', 'string', 'max:2000'],
            'shipping_rate_id' => ['nullable', 'integer', 'exists:shipping_rates,id'],
            'shipping_address' => ['nullable', 'array'],
            'shipping_address.first_name' => ['nullable', 'string', 'max:100'],
            'shipping_address.last_name' => ['nullable', 'string', 'max:100'],
            'shipping_address.phone' => ['nullable', 'string', 'max:40'],
            'shipping_address.address1' => ['nullable', 'string', 'max:255'],
            'shipping_address.address2' => ['nullable', 'string', 'max:255'],
            'shipping_address.city' => ['nullable', 'string', 'max:100'],
            'shipping_address.zone_code' => ['nullable', 'string', 'max:32'],
            'shipping_address.territory_code' => ['nullable', 'string', 'max:8'],
            'shipping_address.postal_code' => ['nullable', 'string', 'max:32'],
            'shipping_address.country' => ['nullable', 'string', 'max:100'],
        ];
    }
}
