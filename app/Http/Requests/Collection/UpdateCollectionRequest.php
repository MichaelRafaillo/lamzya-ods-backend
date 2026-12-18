<?php

declare(strict_types=1);

namespace App\Http\Requests\Collection;

use App\Enums\CollectionMatch;
use App\Enums\CollectionRuleColumn;
use App\Enums\CollectionRuleOperator;
use App\Enums\CollectionSort;
use App\Enums\CollectionStatus;
use App\Enums\CollectionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCollectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $collection = $this->route('collection');

        return $collection && ($this->user()?->can('update', $collection) ?? false);
    }

    protected function prepareForValidation(): void
    {
        foreach (['rules', 'product_ids', 'products'] as $field) {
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
    public function rules(): array
    {
        $collectionId = $this->route('collection')?->id;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('collections', 'slug')->ignore($collectionId)],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'remove_image' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', Rule::enum(CollectionStatus::class)],
            'type' => ['sometimes', Rule::enum(CollectionType::class)],
            'match' => ['sometimes', Rule::enum(CollectionMatch::class)],
            'sort' => ['sometimes', Rule::enum(CollectionSort::class)],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:1000'],
            'product_ids' => ['sometimes', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'products' => ['sometimes', 'array'],
            'products.*.id' => ['required', 'integer', 'exists:products,id'],
            'products.*.position' => ['sometimes', 'integer', 'min:0'],
            'rules' => ['sometimes', 'array'],
            'rules.*.column' => ['required', Rule::enum(CollectionRuleColumn::class)],
            'rules.*.operator' => ['required', Rule::enum(CollectionRuleOperator::class)],
            'rules.*.value' => ['required', 'string', 'max:255'],
            'rules.*.sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
