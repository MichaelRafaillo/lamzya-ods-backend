<?php

declare(strict_types=1);

namespace App\Services\CMS;

use App\Models\CmsBanner;
use App\Services\Admin\AppLogService;
use App\Support\MediaStorage;
use App\Support\StorefrontInvalidator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CmsBannerService
{
    public function __construct(
        private readonly AppLogService $appLogs,
    ) {}

    /**
     * @param  array{search?: string, placement?: string, is_active?: bool|string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = CmsBanner::query()->orderBy('placement')->orderBy('sort_order')->orderByDesc('id');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('title', 'like', "%{$search}%")
                    ->orWhere('subtitle', 'like', "%{$search}%")
                    ->orWhere('placement', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['placement'])) {
            $query->where('placement', $filters['placement']);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = (int) ($filters['per_page'] ?? 15);

        return $query->paginate(max(1, min($perPage, 100)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(
        array $data,
        ?UploadedFile $image = null,
        ?UploadedFile $mobileImage = null,
    ): CmsBanner {
        return DB::transaction(function () use ($data, $image, $mobileImage): CmsBanner {
            if ($image instanceof UploadedFile) {
                $data['image_path'] = MediaStorage::store($image, 'cms/banners');
            }

            if ($mobileImage instanceof UploadedFile) {
                $data['mobile_image_path'] = MediaStorage::store($mobileImage, 'cms/banners');
            }

            $banner = CmsBanner::query()->create(Arr::except($data, ['remove_mobile_image']));
            $this->appLogs->info($banner, 'CMS banner created', $banner->title);

            StorefrontInvalidator::invalidateCms(
                ['cms-banners', 'cms-banners:'.$banner->placement],
                ['/'],
            );

            return $banner;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        CmsBanner $banner,
        array $data,
        ?UploadedFile $image = null,
        ?UploadedFile $mobileImage = null,
    ): CmsBanner {
        return DB::transaction(function () use ($banner, $data, $image, $mobileImage): CmsBanner {
            $previousPlacement = $banner->placement;

            if ($image instanceof UploadedFile) {
                MediaStorage::delete($banner->image_path);
                $data['image_path'] = MediaStorage::store($image, 'cms/banners');
            }

            if (! empty($data['remove_mobile_image']) && $banner->mobile_image_path) {
                MediaStorage::delete($banner->mobile_image_path);
                $data['mobile_image_path'] = null;
            }

            if ($mobileImage instanceof UploadedFile) {
                MediaStorage::delete($banner->mobile_image_path);
                $data['mobile_image_path'] = MediaStorage::store($mobileImage, 'cms/banners');
            }

            $banner->update(Arr::except($data, ['remove_mobile_image']));
            $refreshed = $banner->refresh();

            $this->appLogs->info($refreshed, 'CMS banner updated', $refreshed->title);

            $tags = ['cms-banners', 'cms-banners:'.$refreshed->placement];
            if ($previousPlacement !== $refreshed->placement) {
                $tags[] = 'cms-banners:'.$previousPlacement;
            }

            StorefrontInvalidator::invalidateCms($tags, ['/']);

            return $refreshed;
        });
    }

    public function delete(CmsBanner $banner): void
    {
        DB::transaction(function () use ($banner): void {
            $placement = $banner->placement;

            MediaStorage::delete($banner->image_path);
            MediaStorage::delete($banner->mobile_image_path);

            $this->appLogs->info($banner, 'CMS banner deleted', $banner->title);
            $banner->delete();

            StorefrontInvalidator::invalidateCms(
                ['cms-banners', 'cms-banners:'.$placement],
                ['/'],
            );
        });
    }
}
