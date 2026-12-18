<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront\Concerns;

trait HasPrimaryCollection
{
    /**
     * @return array{id: int, name: string, slug: string}|null
     */
    protected function primaryCollectionSummary(): ?array
    {
        if (! $this->relationLoaded('collections')) {
            return null;
        }

        $collection = $this->collections->first();

        if (! $collection) {
            return null;
        }

        return [
            'id' => $collection->id,
            'name' => $collection->name,
            'slug' => $collection->slug,
        ];
    }
}
