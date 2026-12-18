<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Http\Resources\ProductOptionResource;
use App\Http\Resources\Storefront\Concerns\HasPrimaryCollection;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class StorefrontProductDetailResource extends JsonResource
{
    use HasPrimaryCollection;
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $variants = $this->relationLoaded('variants') ? $this->variants : collect();
        $totalAvailable = $variants->sum(
            static fn ($variant): int => max(0, (int) ($variant->storefront_available_quantity ?? 0)),
        );

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'seo' => [
                'meta_title' => $this->meta_title ?: $this->name,
                'meta_description' => $this->meta_description,
            ],
            'published_at' => $this->published_at?->toIso8601String(),
            'in_stock' => $totalAvailable > 0,
            'collection' => $this->primaryCollectionSummary(),
            'collections' => $this->relationLoaded('collections')
                ? $this->collections->map(static fn ($collection): array => [
                    'id' => $collection->id,
                    'name' => $collection->name,
                    'slug' => $collection->slug,
                ])->values()->all()
                : [],
            'category' => $this->primaryCollectionSummary(),
            'images' => $this->relationLoaded('images')
                ? $this->images->map(static fn ($image): array => [
                    'id' => $image->id,
                    'url' => $image->url,
                    'sort_order' => $image->sort_order,
                    'is_primary' => $image->is_primary,
                ])->values()->all()
                : [],
            'options' => $this->relationLoaded('options')
                ? ProductOptionResource::collection($this->options)->resolve($request)
                : [],
            'variants' => StorefrontVariantResource::collection($variants)->resolve($request),
        ];
    }
}
