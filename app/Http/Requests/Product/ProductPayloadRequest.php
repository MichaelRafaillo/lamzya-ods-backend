<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use App\Enums\ProductStatus;
use App\Enums\VariantStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class ProductPayloadRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['options', 'variants', 'remove_image_ids', 'collection_ids'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $decoded = json_decode($this->input($field), true);
                if (is_array($decoded)) {
                    $this->merge([$field => $decoded]);
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function productRules(?int $productId = null): array
    {
        return [
            'collection_ids' => ['sometimes', 'array'],
            'collection_ids.*' => ['integer', 'exists:collections,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('products', 'slug')->ignore($productId),
            ],
            'description' => ['nullable', 'string'],
            'brand' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', Rule::enum(ProductStatus::class)],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:1000'],
            'published_at' => ['nullable', 'date'],
            'options' => ['sometimes', 'array'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.name' => ['required_with:options', 'string', 'max:255'],
            'options.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'options.*.values' => ['sometimes', 'array'],
            'options.*.values.*.id' => ['nullable', 'integer'],
            'options.*.values.*.client_key' => ['nullable', 'string', 'max:100'],
            'options.*.values.*.value' => ['required_with:options.*.values', 'string', 'max:255'],
            'options.*.values.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.title' => ['nullable', 'string', 'max:255'],
            'variants.*.sku' => ['required', 'string', 'max:255'],
            'variants.*.barcode' => ['nullable', 'string', 'max:255'],
            'variants.*.selling_price' => ['sometimes', 'numeric', 'min:0'],
            'variants.*.compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.cost_price' => ['sometimes', 'numeric', 'min:0'],
            'variants.*.weight' => ['nullable', 'numeric', 'min:0'],
            'variants.*.is_default' => ['sometimes', 'boolean'],
            'variants.*.status' => ['sometimes', Rule::enum(VariantStatus::class)],
            'variants.*.option_value_ids' => ['sometimes', 'array'],
            'variants.*.option_value_ids.*' => ['integer'],
            'variants.*.option_value_client_keys' => ['sometimes', 'array'],
            'variants.*.option_value_client_keys.*' => ['string', 'max:100'],
            'images' => ['sometimes', 'array'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'remove_image_ids' => ['sometimes', 'array'],
            'remove_image_ids.*' => ['integer'],
        ];
    }
}
