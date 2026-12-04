<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\InventoryPurchase
 */
class InventoryPurchaseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status;

        return [
            'id' => $this->id,
            'inventory_id' => $this->inventory_id,
            'inventory_name' => $this->whenLoaded('inventory', fn () => $this->inventory?->name),
            'reference' => $this->reference,
            'notes' => $this->notes,
            'status' => $status?->value,
            'status_label' => $status?->label(),
            'created_by' => $this->created_by,
            'creator_name' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'items_count' => $this->whenCounted('items'),
            'total_units' => isset($this->total_units) ? (int) $this->total_units : null,
            'items' => InventoryPurchaseItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
