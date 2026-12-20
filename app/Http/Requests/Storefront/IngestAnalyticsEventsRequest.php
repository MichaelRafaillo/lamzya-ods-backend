<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use App\Enums\AnalyticsDeviceType;
use App\Enums\AnalyticsEventType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IngestAnalyticsEventsRequest extends FormRequest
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
            'events' => ['required', 'array', 'min:1', 'max:20'],
            'events.*.visitor_id' => ['required', 'uuid'],
            'events.*.session_id' => ['required', 'uuid'],
            'events.*.event' => ['required', 'string', Rule::in(AnalyticsEventType::values())],
            'events.*.occurred_at' => ['nullable', 'date'],
            'events.*.path' => ['nullable', 'string', 'max:500'],
            'events.*.product_id' => ['nullable', 'integer', 'min:1'],
            'events.*.variant_id' => ['nullable', 'integer', 'min:1'],
            'events.*.cart_token' => ['nullable', 'string', 'max:100'],
            'events.*.customer_id' => ['nullable', 'integer', 'min:1'],
            'events.*.order_id' => ['nullable', 'integer', 'min:1'],
            'events.*.device_type' => ['nullable', 'string', Rule::in(AnalyticsDeviceType::values())],
            'events.*.value' => ['nullable', 'numeric', 'min:0'],
            'events.*.currency' => ['nullable', 'string', 'max:8'],
            'events.*.meta' => ['nullable', 'array'],
            'events.*.meta.device_type' => ['nullable', 'string', Rule::in(AnalyticsDeviceType::values())],
            'events.*.meta.event_id' => ['nullable', 'string', 'max:64'],
            'events.*.meta.fbp' => ['nullable', 'string', 'max:255'],
            'events.*.meta.fbc' => ['nullable', 'string', 'max:255'],
            'events.*.meta.quantity' => ['nullable', 'integer', 'min:1'],
            'events.*.meta.value' => ['nullable', 'numeric', 'min:0'],
            'events.*.meta.currency' => ['nullable', 'string', 'max:8'],
        ];
    }
}
