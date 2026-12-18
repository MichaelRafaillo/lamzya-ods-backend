<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Models\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Collection
 */
class StorefrontCollectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'subtitle' => $this->subtitle,
            'description' => $this->description,
            'image_url' => $this->image_url,
            'sort' => $this->sort?->value,
            'seo' => [
                'meta_title' => $this->meta_title ?: $this->name,
                'meta_description' => $this->meta_description,
            ],
            'products_count' => (int) ($this->active_products_count ?? $this->products_count ?? 0),
        ];
    }
}
