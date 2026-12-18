<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Models\CmsPage;
use App\Services\CMS\CmsSectionSchema;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CmsPage
 */
class StorefrontCmsPageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $sections = CmsSectionSchema::normalize($this->blocks ?? []);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'body' => $this->body,
            'sections' => $sections,
            // Keep blocks for older clients; same normalized list.
            'blocks' => $sections,
            'seo' => [
                'meta_title' => $this->meta_title ?: $this->title,
                'meta_description' => $this->meta_description,
            ],
            'published_at' => $this->published_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
