<?php

declare(strict_types=1);

namespace App\Services\CMS;

use App\Enums\CmsPageStatus;
use App\Http\Resources\Storefront\StorefrontCmsBannerResource;
use App\Http\Resources\Storefront\StorefrontCmsPageResource;
use App\Models\CmsBanner;
use App\Models\CmsPage;
use App\Support\StorefrontCache;
use Carbon\Carbon;

class StorefrontCmsService
{
    /**
     * @return array<string, mixed>|null
     */
    public function pageBySlug(string $slug): ?array
    {
        return StorefrontCache::rememberNotNull('cms', 'page:'.$slug, function () use ($slug): ?array {
            $page = CmsPage::query()
                ->where('slug', $slug)
                ->where('status', CmsPageStatus::Published->value)
                ->first();

            if (! $page) {
                return null;
            }

            return (new StorefrontCmsPageResource($page))->resolve();
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function banners(?string $placement = null): array
    {
        $placementKey = trim((string) $placement);
        $cacheKey = 'banners:'.($placementKey !== '' ? $placementKey : 'all');

        $activeRecords = StorefrontCache::remember('cms', $cacheKey, function () use ($placementKey): array {
            $query = CmsBanner::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderByDesc('id');

            if ($placementKey !== '') {
                $query->where('placement', $placementKey);
            }

            return $query->get()->map(static fn (CmsBanner $banner): array => [
                'payload' => (new StorefrontCmsBannerResource($banner))->resolve(),
                'starts_at' => $banner->starts_at?->toIso8601String(),
                'ends_at' => $banner->ends_at?->toIso8601String(),
            ])->all();
        });

        $now = now();
        $visible = [];

        foreach ($activeRecords as $record) {
            if ($record['starts_at'] !== null && Carbon::parse($record['starts_at'])->isAfter($now)) {
                continue;
            }

            if ($record['ends_at'] !== null && Carbon::parse($record['ends_at'])->isBefore($now)) {
                continue;
            }

            $visible[] = $record['payload'];
        }

        return $visible;
    }
}
