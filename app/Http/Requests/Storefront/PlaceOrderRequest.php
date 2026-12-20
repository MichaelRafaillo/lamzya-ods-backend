<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;

class PlaceOrderRequest extends FormRequest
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
        $sanctumUser = $this->user('sanctum');
        $isCustomer = $sanctumUser instanceof Customer;
        $usingSavedAddress = $isCustomer && $this->filled('address_id');

        return [
            'address_id' => ['nullable', 'integer'],
            'save_address' => ['sometimes', 'boolean'],
            'customer' => ['sometimes', 'array'],
            'customer.first_name' => [$isCustomer ? 'nullable' : 'required_without:shipping_address.first_name', 'string', 'max:120'],
            'customer.last_name' => ['nullable', 'string', 'max:120'],
            'customer.email' => [$isCustomer ? 'nullable' : 'required_without_all:email,customer.phone,phone,shipping_address.phone', 'nullable', 'email', 'max:190'],
            'customer.phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'shipping_address' => [$usingSavedAddress ? 'nullable' : 'required', 'array'],
            'shipping_address.first_name' => [$usingSavedAddress ? 'nullable' : 'required_without:customer.first_name', 'string', 'max:120'],
            'shipping_address.last_name' => ['nullable', 'string', 'max:120'],
            'shipping_address.company' => ['nullable', 'string', 'max:150'],
            'shipping_address.address1' => [$usingSavedAddress ? 'nullable' : 'required', 'string', 'max:255'],
            'shipping_address.address2' => ['nullable', 'string', 'max:255'],
            'shipping_address.city' => [$usingSavedAddress ? 'nullable' : 'required', 'string', 'max:120'],
            'shipping_address.province' => ['nullable', 'string', 'max:120'],
            'shipping_address.zip' => ['nullable', 'string', 'max:30'],
            'shipping_address.territory_code' => ['sometimes', 'string', 'min:2', 'max:3'],
            'shipping_address.zone_code' => ['nullable', 'string', 'max:20'],
            'shipping_address.country' => ['nullable', 'string', 'max:100'],
            'shipping_address.phone' => [$usingSavedAddress ? 'nullable' : 'required_without_all:phone,customer.phone', 'nullable', 'string', 'max:40'],
            'shipping_rate_id' => ['required', 'integer', 'exists:shipping_rates,id'],
            'payment_method' => ['sometimes', 'string', 'in:cod,cash_on_delivery,cash,instapay'],
            'discount_code' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:1000'],
            'analytics_visitor_id' => ['nullable', 'uuid'],
            'analytics_session_id' => ['nullable', 'uuid'],
            'analytics_event_id' => ['nullable', 'uuid'],
        ];
    }
}
