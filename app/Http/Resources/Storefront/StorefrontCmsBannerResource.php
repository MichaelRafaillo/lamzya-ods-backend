<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Models\CmsBanner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CmsBanner
 */
class StorefrontCmsBannerResource extends JsonResource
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
            'image_url' => $this->image_url,
            'mobile_image_url' => $this->mobile_image_url,
            'cta_label' => $this->cta_label,
            'cta_url' => $this->cta_url,
            'sort_order' => $this->sort_order,
        ];
    }
}
