<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\CmsBanner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CmsBanner
 */
class CmsBannerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'placement' => $this->placement,
            'image_path' => $this->image_path,
            'image_url' => $this->image_url,
            'mobile_image_path' => $this->mobile_image_path,
            'mobile_image_url' => $this->mobile_image_url,
            'cta_label' => $this->cta_label,
            'cta_url' => $this->cta_url,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
