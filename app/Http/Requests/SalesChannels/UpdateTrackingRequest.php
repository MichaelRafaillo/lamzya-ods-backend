<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesChannels;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTrackingRequest extends FormRequest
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
            'pixel_enabled' => ['sometimes', 'boolean'],
            'capi_enabled' => ['sometimes', 'boolean'],
            'pixel_id' => ['nullable', 'string', 'max:100'],
            'api_secret' => ['nullable', 'string', 'max:255'],
            'respect_consent' => ['sometimes', 'boolean'],
            'event_toggles' => ['sometimes', 'array'],
            'event_toggles.product_viewed' => ['sometimes', 'boolean'],
            'event_toggles.product_added_to_cart' => ['sometimes', 'boolean'],
            'event_toggles.checkout_started' => ['sometimes', 'boolean'],
            'event_toggles.order_confirmed' => ['sometimes', 'boolean'],
        ];
    }
}
