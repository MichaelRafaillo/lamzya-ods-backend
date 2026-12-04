<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\InventoryTransaction
 */
class InventoryTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $type = $this->type;

        return [
            'id' => $this->id,
            'inventory_id' => $this->inventory_id,
            'variant_id' => $this->variant_id,
            'type' => $type?->value,
            'type_label' => $type?->label(),
            'quantity' => $this->quantity,
            'balance_after' => $this->balance_after,
            'balance_after_label' => in_array($type?->value, ['reserve', 'release'], true)
                ? 'available_after'
                : 'on_hand_after',
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'user_id' => $this->user_id,
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'variant' => $this->whenLoaded('variant', fn () => [
                'id' => $this->variant?->id,
                'title' => $this->variant?->title,
                'sku' => $this->variant?->sku,
                'product_name' => $this->variant?->relationLoaded('product')
                    ? $this->variant?->product?->name
                    : null,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}
