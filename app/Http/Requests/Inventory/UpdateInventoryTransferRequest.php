<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInventoryTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $transfer = $this->route('inventory_transfer');

        return $transfer && ($this->user()?->can('update', $transfer) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from_inventory_id' => ['sometimes', 'integer', 'exists:inventories,id'],
            'to_inventory_id' => ['sometimes', 'integer', 'exists:inventories,id', 'different:from_inventory_id'],
            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.variant_id' => ['required_with:items', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
        ];
    }
}
