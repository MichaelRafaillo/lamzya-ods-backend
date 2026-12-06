<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $inventory = $this->route('inventory');

        return $inventory && ($this->user()?->can('update', $inventory) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $inventoryId = $this->route('inventory')?->id;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => ['sometimes', 'required', 'string', 'max:50', 'alpha_dash', Rule::unique('inventories', 'code')->ignore($inventoryId)],
            'address' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
            'is_storefront' => ['sometimes', 'boolean'],
        ];
    }
}
