<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductVariant
 */
class ProductVariantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'title' => $this->title,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'selling_price' => $this->selling_price,
            'compare_at_price' => $this->compare_at_price,
            'cost_price' => $this->cost_price,
            'weight' => $this->weight,
            'is_default' => $this->is_default,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'option_value_ids' => $this->whenLoaded('optionValues', fn () => $this->optionValues->pluck('id')->values()->all()),
            'option_values' => $this->whenLoaded('optionValues', fn () => $this->optionValues->map(fn ($value) => [
                'id' => $value->id,
                'value' => $value->value,
                'option_id' => $value->product_option_id,
                'option_name' => $value->relationLoaded('option') ? $value->option?->name : null,
            ])),
            'images' => VariantImageResource::collection($this->whenLoaded('images')),
        ];
    }
}
