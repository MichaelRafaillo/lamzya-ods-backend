<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class StorefrontProductCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $defaultVariant = $this->relationLoaded('variants')
            ? ($this->variants->firstWhere('is_default', true) ?? $this->variants->first())
            : null;

        $primaryImage = $this->relationLoaded('images')
            ? ($this->images->firstWhere('is_primary', true) ?? $this->images->first())
            : null;

        $availableQty = max(0, (int) ($this->storefront_available_quantity ?? 0));

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'category' => $this->relationLoaded('category') && $this->category ? [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ] : null,
            'primary_image_url' => $primaryImage?->url,
            'price' => $defaultVariant?->selling_price,
            'compare_at_price' => $defaultVariant?->compare_at_price,
            'in_stock' => $availableQty > 0,
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}
