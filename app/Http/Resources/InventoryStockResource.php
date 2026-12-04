<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\InventoryStock
 */
class InventoryStockResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'inventory_id' => $this->inventory_id,
            'variant_id' => $this->variant_id,
            'quantity' => $this->quantity,
            'reserved_quantity' => $this->reserved_quantity,
            'available_quantity' => $this->available_quantity,
            'variant' => $this->whenLoaded('variant', fn () => [
                'id' => $this->variant?->id,
                'title' => $this->variant?->title,
                'sku' => $this->variant?->sku,
                'product_id' => $this->variant?->product_id,
                'product_name' => $this->variant?->relationLoaded('product') ? $this->variant?->product?->name : null,
            ]),
            'inventory' => $this->whenLoaded('inventory', fn () => [
                'id' => $this->inventory?->id,
                'name' => $this->inventory?->name,
                'code' => $this->inventory?->code,
            ]),
        ];
    }
}
