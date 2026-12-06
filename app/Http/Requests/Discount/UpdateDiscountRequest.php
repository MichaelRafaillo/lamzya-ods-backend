<?php

declare(strict_types=1);

namespace App\Http\Requests\Discount;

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
            // Either date may be omitted from the request, so fall back to the stored value for each.
            $startsAt = array_key_exists('starts_at', $this->all())
                ? $this->input('starts_at')
                : $discount?->starts_at;

            $endsAt = array_key_exists('ends_at', $this->all())
                ? $this->input('ends_at')
                : $discount?->ends_at;

            if ($startsAt === null || $endsAt === null) {
                return;
            }

            if (Carbon::parse($endsAt)->lt(Carbon::parse($startsAt))) {
                $validator->errors()->add('ends_at', 'The ends at field must be a date after or equal to the starts at date.');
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
            'code' => ['sometimes', 'string', 'max:64', Rule::unique('discounts', 'code')->ignore($discount?->id)],
            'type' => ['sometimes', 'string', Rule::in(DiscountType::values())],
            'value' => ['sometimes', 'numeric', 'gt:0'],
            'min_subtotal' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            // Ordering against starts_at is checked in withValidator(), since starts_at may come from the stored discount.
        ];
    }
}
