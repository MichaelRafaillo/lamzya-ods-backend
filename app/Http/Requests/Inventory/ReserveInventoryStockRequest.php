<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class ReserveInventoryStockRequest extends FormRequest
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
        return [
            'reserved_quantity' => ['required', 'integer', 'min:0'],
        ];
    }
}
