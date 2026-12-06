<?php

declare(strict_types=1);

namespace App\Http\Requests\Discount;

use App\Enums\DiscountType;
use Illuminate\Validation\Validator;

trait EnsuresPercentageValueWithinLimit
{
    /**
     * Percentage discounts are expressed as 1–100. The value is validated against the
     * type being saved; on update, unchanged fields fall back to the stored discount.
     */
    protected function ensurePercentageValueWithinLimit(
        Validator $validator,
        ?string $fallbackType = null,
        mixed $fallbackValue = null,
    ): void {
        $validator->after(function (Validator $validator) use ($fallbackType, $fallbackValue): void {
            $type = $this->input('type', $fallbackType);
            $value = $this->input('value', $fallbackValue);

            if ($type !== DiscountType::Percentage->value || ! is_numeric($value)) {
                return;
            }

            if ((float) $value > 100) {
                $validator->errors()->add('value', 'A percentage discount cannot be greater than 100.');
            }
        });
    }
}
