<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use Illuminate\Validation\Rule;

class UpdateProductRequest extends ProductPayloadRequest
{
    public function authorize(): bool
    {
        $product = $this->route('product');

        return $product && ($this->user()?->can('update', $product) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = $this->productRules($this->route('product')?->id);

        $rules['category_id'] = ['sometimes', 'required', 'integer', 'exists:categories,id'];
        $rules['name'] = ['sometimes', 'required', 'string', 'max:255'];

        $variants = $this->input('variants', []);
        foreach ($variants as $index => $variant) {
            $variantId = $variant['id'] ?? null;
            $rules["variants.{$index}.sku"] = [
                'required',
                'string',
                'max:255',
                Rule::unique('product_variants', 'sku')->ignore($variantId),
            ];
        }

        return $rules;
    }
}
