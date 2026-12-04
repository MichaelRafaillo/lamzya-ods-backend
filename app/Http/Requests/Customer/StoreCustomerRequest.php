<?php

declare(strict_types=1);

namespace App\Http\Requests\Customer;

use App\Enums\EmailMarketingState;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Customer::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'shopify_gid' => ['nullable', 'string', 'max:255', 'unique:customers,shopify_gid'],
            'first_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', 'unique:customers,email'],
            'email_marketing_state' => ['sometimes', Rule::enum(EmailMarketingState::class)],
            'phone' => ['nullable', 'string', 'max:50'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:100'],
            'addresses' => ['nullable', 'array'],
            'addresses.*.id' => ['nullable', 'integer'],
            'addresses.*.shopify_gid' => ['nullable', 'string', 'max:255'],
            'addresses.*.first_name' => ['nullable', 'string', 'max:255'],
            'addresses.*.last_name' => ['nullable', 'string', 'max:255'],
            'addresses.*.company' => ['nullable', 'string', 'max:255'],
            'addresses.*.address1' => ['nullable', 'string', 'max:255'],
            'addresses.*.address2' => ['nullable', 'string', 'max:255'],
            'addresses.*.city' => ['nullable', 'string', 'max:255'],
            'addresses.*.province' => ['nullable', 'string', 'max:255'],
            'addresses.*.zip' => ['nullable', 'string', 'max:50'],
            'addresses.*.territory_code' => ['nullable', 'string', 'max:3'],
            'addresses.*.zone_code' => ['nullable', 'string', 'max:10'],
            'addresses.*.country' => ['nullable', 'string', 'max:255'],
            'addresses.*.phone_number' => ['nullable', 'string', 'max:50'],
            'addresses.*.is_default' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $hasIdentity = filled($this->input('first_name'))
                || filled($this->input('last_name'))
                || filled($this->input('email'))
                || filled($this->input('phone'));

            if (! $hasIdentity) {
                $validator->errors()->add(
                    'first_name',
                    'Provide at least a name, email, or phone number.',
                );
            }
        });
    }
}
