<?php

declare(strict_types=1);

namespace App\Http\Requests\Discount;

use App\Enums\DiscountAppliesTo;
use App\Enums\DiscountClass;
use App\Enums\DiscountCustomerEligibility;
use App\Enums\DiscountMethod;
use App\Enums\DiscountType;
use App\Models\Discount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateDiscountRequest extends FormRequest
{
    use EnsuresPercentageValueWithinLimit;

    public function authorize(): bool
    {
        return true;
    }

    public function withValidator(Validator $validator): void
    {
        /** @var Discount|null $discount */
        $discount = $this->route('discount');

        $this->ensurePercentageValueWithinLimit(
            $validator,
            $discount?->type?->value,
            $discount?->value,
        );

        $validator->after(function (Validator $validator) use ($discount): void {
            $startsAt = array_key_exists('starts_at', $this->all())
                ? $this->input('starts_at')
                : $discount?->starts_at;

            $endsAt = array_key_exists('ends_at', $this->all())
                ? $this->input('ends_at')
                : $discount?->ends_at;

            if ($startsAt !== null && $endsAt !== null && Carbon::parse($endsAt)->lt(Carbon::parse($startsAt))) {
                $validator->errors()->add('ends_at', 'The ends at field must be a date after or equal to the starts at date.');
            }

            $method = $this->input('method', $discount?->method?->value);
            $code = array_key_exists('code', $this->all()) ? $this->input('code') : $discount?->code;
            if ($method === DiscountMethod::Code->value && blank($code)) {
                $validator->errors()->add('code', 'A discount code is required for code discounts.');
            }

            $eligibility = $this->input(
                'customer_eligibility',
                $discount?->customer_eligibility?->value ?? DiscountCustomerEligibility::All->value,
            );
            $segmentIds = array_key_exists('customer_segment_ids', $this->all())
                ? $this->input('customer_segment_ids')
                : $discount?->customerSegments()?->pluck('customer_segments.id')->all();

            if ($eligibility === DiscountCustomerEligibility::SpecificSegments->value && blank($segmentIds)) {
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
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Discount|null $discount */
        $discount = $this->route('discount');

        return [
            'title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'method' => ['sometimes', 'string', Rule::in(DiscountMethod::values())],
            'class' => ['sometimes', 'string', Rule::in(DiscountClass::values())],
            'code' => ['sometimes', 'nullable', 'string', 'max:64', Rule::unique('discounts', 'code')->ignore($discount?->id)],
            'type' => ['sometimes', 'string', Rule::in(DiscountType::values())],
            'applies_to' => ['sometimes', 'string', Rule::in(DiscountAppliesTo::values())],
            'customer_eligibility' => ['sometimes', 'string', Rule::in(DiscountCustomerEligibility::values())],
            'customer_segment_ids' => ['sometimes', 'nullable', 'array'],
            'customer_segment_ids.*' => ['integer', 'exists:customer_segments,id'],
            'value' => ['sometimes', 'numeric', 'gt:0'],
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
            'ends_at' => ['nullable', 'date'],
            'collection_ids' => ['sometimes', 'nullable', 'array'],
            'collection_ids.*' => ['integer', 'exists:collections,id'],
            'product_ids' => ['sometimes', 'nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'buy_collection_ids' => ['sometimes', 'nullable', 'array'],
            'buy_collection_ids.*' => ['integer', 'exists:collections,id'],
            'buy_product_ids' => ['sometimes', 'nullable', 'array'],
            'buy_product_ids.*' => ['integer', 'exists:products,id'],
            'get_collection_ids' => ['sometimes', 'nullable', 'array'],
            'get_collection_ids.*' => ['integer', 'exists:collections,id'],
            'get_product_ids' => ['sometimes', 'nullable', 'array'],
            'get_product_ids.*' => ['integer', 'exists:products,id'],
        ];
    }
}
