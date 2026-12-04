<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use App\Models\Product;

class StoreProductRequest extends ProductPayloadRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Product::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = $this->productRules();

        $rules['variants.*.sku'] = ['required', 'string', 'max:255', 'distinct', 'unique:product_variants,sku'];

        return $rules;
    }
}
