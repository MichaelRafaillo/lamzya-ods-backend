<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductVariant
 */
class StorefrontVariantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $availableQty = max(0, (int) ($this->storefront_available_quantity ?? 0));

        return [
            'id' => $this->id,
            'title' => $this->title,
            'sku' => $this->sku,
            'price' => $this->selling_price,
            'compare_at_price' => $this->compare_at_price,
            'weight' => $this->weight,
            'is_default' => $this->is_default,
            'in_stock' => $availableQty > 0,
            'available_quantity' => $availableQty,
            'option_value_ids' => $this->relationLoaded('optionValues')
                ? $this->optionValues->pluck('id')->values()->all()
                : [],
            'option_values' => $this->relationLoaded('optionValues')
                ? $this->optionValues->map(static fn ($value): array => [
                    'id' => $value->id,
                    'value' => $value->value,
                    'option_id' => $value->product_option_id,
                    'option_name' => $value->relationLoaded('option') ? $value->option?->name : null,
                ])->values()->all()
                : [],
            'images' => $this->relationLoaded('images')
                ? $this->images->map(static fn ($image): array => [
                    'id' => $image->id,
                    'url' => $image->url,
                    'sort_order' => $image->sort_order,
                    'is_primary' => $image->is_primary,
                ])->values()->all()
                : [],
        ];
    }
}
