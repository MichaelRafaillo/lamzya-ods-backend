<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $defaultVariant = $this->relationLoaded('variants')
            ? $this->variants->firstWhere('is_default', true) ?? $this->variants->first()
            : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'brand' => $this->brand,
            'collection_ids' => $this->whenLoaded(
                'collections',
                fn () => $this->collections->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ),
            'collections' => $this->whenLoaded(
                'collections',
                fn () => $this->collections->map(fn ($collection) => [
                    'id' => $collection->id,
                    'name' => $collection->name,
                    'slug' => $collection->slug,
                    'type' => $collection->type?->value,
                ])->values()->all(),
            ),
            'collection_name' => $this->whenLoaded(
                'collections',
                fn () => $this->collections->pluck('name')->filter()->implode(', '),
            ),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'published_at' => $this->published_at?->toIso8601String(),
            'default_variant' => $defaultVariant ? [
                'id' => $defaultVariant->id,
                'sku' => $defaultVariant->sku,
                'selling_price' => $defaultVariant->selling_price,
                'compare_at_price' => $defaultVariant->compare_at_price,
            ] : null,
            'options' => ProductOptionResource::collection($this->whenLoaded('options')),
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
            'images' => ProductImageResource::collection($this->whenLoaded('images')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
