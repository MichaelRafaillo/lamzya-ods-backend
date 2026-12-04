<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\InventoryPurchaseItem
 */
class InventoryPurchaseItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'inventory_purchase_id' => $this->inventory_purchase_id,
            'variant_id' => $this->variant_id,
            'quantity' => $this->quantity,
            'variant' => $this->whenLoaded('variant', fn () => [
                'id' => $this->variant?->id,
                'title' => $this->variant?->title,
                'sku' => $this->variant?->sku,
                'product_name' => $this->variant?->relationLoaded('product')
                    ? $this->variant?->product?->name
                    : null,
            ]),
        ];
    }
}
