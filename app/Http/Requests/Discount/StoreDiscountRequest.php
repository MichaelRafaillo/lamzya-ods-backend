<?php

declare(strict_types=1);

namespace App\Http\Requests\Discount;

use App\Enums\DiscountAppliesTo;
use App\Enums\DiscountClass;
use App\Enums\DiscountCustomerEligibility;
use App\Enums\DiscountMethod;
use App\Enums\DiscountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreDiscountRequest extends FormRequest
{
    use EnsuresPercentageValueWithinLimit;

    public function authorize(): bool
    {
        return true;
    }

    public function withValidator(Validator $validator): void
    {
        $this->ensurePercentageValueWithinLimit($validator);

        $validator->after(function (Validator $validator): void {
            $method = $this->input('method', DiscountMethod::Code->value);
            $code = $this->input('code');

            if ($method === DiscountMethod::Code->value && blank($code)) {
                $validator->errors()->add('code', 'A discount code is required for code discounts.');
            }

            $class = $this->input('class', DiscountClass::Order->value);
            if ($class === DiscountClass::Bxgy->value) {
                if ((int) $this->input('bxgy_buy_quantity', 0) < 1) {
                    $validator->errors()->add('bxgy_buy_quantity', 'Buy quantity must be at least 1.');
                }
                if ((int) $this->input('bxgy_get_quantity', 0) < 1) {
                    $validator->errors()->add('bxgy_get_quantity', 'Get quantity must be at least 1.');
                }
            }

            $appliesTo = $this->input('applies_to', DiscountAppliesTo::All->value);
            if ($appliesTo === DiscountAppliesTo::SpecificCollections->value
                && blank($this->input('collection_ids'))
                && blank($this->input('buy_collection_ids'))) {
                $validator->errors()->add('collection_ids', 'Select at least one collection.');
            }
            if ($appliesTo === DiscountAppliesTo::SpecificProducts->value
                && blank($this->input('product_ids'))
                && blank($this->input('buy_product_ids'))) {
                $validator->errors()->add('product_ids', 'Select at least one product.');
            }

            $eligibility = $this->input('customer_eligibility', DiscountCustomerEligibility::All->value);
            if ($eligibility === DiscountCustomerEligibility::SpecificSegments->value
                && blank($this->input('customer_segment_ids'))) {
                $validator->errors()->add('customer_segment_ids', 'Select at least one customer segment.');
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => strtoupper(trim((string) $this->input('code'))),
            ]);
        }

        if (! $this->has('method')) {
            $this->merge(['method' => DiscountMethod::Code->value]);
        }

        if (! $this->has('class')) {
            $this->merge(['class' => DiscountClass::Order->value]);
        }

        if (! $this->has('applies_to')) {
            $this->merge(['applies_to' => DiscountAppliesTo::All->value]);
        }

        if ($this->input('class') === DiscountClass::Shipping->value && ! $this->filled('value')) {
            $this->merge([
                'type' => DiscountType::Percentage->value,
                'value' => 100,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $method = $this->input('method', DiscountMethod::Code->value);

        return [
            'title' => ['nullable', 'string', 'max:160'],
            'method' => ['required', 'string', Rule::in(DiscountMethod::values())],
            'class' => ['required', 'string', Rule::in(DiscountClass::values())],
            'code' => [
                Rule::requiredIf($method === DiscountMethod::Code->value),
                'nullable',
                'string',
                'max:64',
                'unique:discounts,code',
            ],
            'type' => ['required', 'string', Rule::in(DiscountType::values())],
            'applies_to' => ['required', 'string', Rule::in(DiscountAppliesTo::values())],
            'customer_eligibility' => ['sometimes', 'string', Rule::in(DiscountCustomerEligibility::values())],
            'customer_segment_ids' => ['nullable', 'array'],
            'customer_segment_ids.*' => ['integer', 'exists:customer_segments,id'],
            'value' => ['required', 'numeric', 'gt:0'],
            'min_subtotal' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'once_per_order' => ['sometimes', 'boolean'],
            'combines_with_product' => ['sometimes', 'boolean'],
            'combines_with_order' => ['sometimes', 'boolean'],
            'combines_with_shipping' => ['sometimes', 'boolean'],
            'bxgy_buy_quantity' => ['nullable', 'integer', 'min:1'],
            'bxgy_get_quantity' => ['nullable', 'integer', 'min:1'],
            'bxgy_get_value_type' => ['nullable', 'string', Rule::in(DiscountType::values())],
            'bxgy_get_value' => ['nullable', 'numeric', 'gt:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'collection_ids' => ['nullable', 'array'],
            'collection_ids.*' => ['integer', 'exists:collections,id'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'buy_collection_ids' => ['nullable', 'array'],
            'buy_collection_ids.*' => ['integer', 'exists:collections,id'],
            'buy_product_ids' => ['nullable', 'array'],
            'buy_product_ids.*' => ['integer', 'exists:products,id'],
            'get_collection_ids' => ['nullable', 'array'],
            'get_collection_ids.*' => ['integer', 'exists:collections,id'],
            'get_product_ids' => ['nullable', 'array'],
            'get_product_ids.*' => ['integer', 'exists:products,id'],
        ];
    }
}
