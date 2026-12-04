<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\InventoryTransfer
 */
class InventoryTransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status;

        return [
            'id' => $this->id,
            'from_inventory_id' => $this->from_inventory_id,
            'to_inventory_id' => $this->to_inventory_id,
            'from_inventory_name' => $this->whenLoaded('fromInventory', fn () => $this->fromInventory?->name),
            'to_inventory_name' => $this->whenLoaded('toInventory', fn () => $this->toInventory?->name),
            'status' => $status?->value,
            'status_label' => $status?->label(),
            'created_by' => $this->created_by,
            'creator_name' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'items_count' => $this->whenCounted('items'),
            'total_units' => isset($this->total_units) ? (int) $this->total_units : null,
            'items' => InventoryTransferItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
