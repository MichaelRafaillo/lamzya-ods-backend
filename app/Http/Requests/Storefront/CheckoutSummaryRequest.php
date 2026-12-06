<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutSummaryRequest extends FormRequest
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
            'shipping_address' => ['required', 'array'],
            'shipping_address.territory_code' => ['sometimes', 'string', 'min:2', 'max:3'],
            'shipping_address.zone_code' => ['nullable', 'string', 'max:20'],
            'shipping_address.city' => ['nullable', 'string', 'max:120'],
            'shipping_rate_id' => ['nullable', 'integer', 'exists:shipping_rates,id'],
            'discount_code' => ['nullable', 'string', 'max:64'],
        ];
    }
}
