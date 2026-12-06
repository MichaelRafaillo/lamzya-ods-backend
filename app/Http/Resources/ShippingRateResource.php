<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ShippingRate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ShippingRate
 */
class ShippingRateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'territory_code' => $this->territory_code,
            'zone_codes' => $this->zone_codes ?? [],
            'shipment_method' => $this->shipment_method?->value,
            'shipment_method_label' => $this->shipment_method?->label(),
            'price' => (float) $this->price,
            'free_shipping_threshold' => $this->free_shipping_threshold !== null ? (float) $this->free_shipping_threshold : null,
            'estimated_days_min' => $this->estimated_days_min,
            'estimated_days_max' => $this->estimated_days_max,
            'sort_order' => $this->sort_order,
            'is_active' => (bool) $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
