<?php

declare(strict_types=1);

namespace App\Services\CMS;

use App\Enums\CmsPageStatus;
use App\Models\CmsPage;
use App\Services\Admin\AppLogService;
use App\Support\SlugGenerator;
use App\Support\StorefrontInvalidator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CmsPageService
{
    public function __construct(
        private readonly AppLogService $appLogs,
    ) {}

    /**
     * @param  array{search?: string, status?: string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = CmsPage::query()->latest('updated_at')->latest('id');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('title', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $perPage = (int) ($filters['per_page'] ?? 15);

        return $query->paginate(max(1, min($perPage, 100)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): CmsPage
    {
        return DB::transaction(function () use ($data): CmsPage {
            $slugSource = ! empty($data['slug']) ? (string) $data['slug'] : (string) $data['title'];
            $data['slug'] = SlugGenerator::unique($slugSource, 'cms_pages');

            if (($data['status'] ?? CmsPageStatus::Draft->value) === CmsPageStatus::Published->value && empty($data['published_at'])) {
                $data['published_at'] = now();
            }

            $page = CmsPage::query()->create($data);
            $this->appLogs->info($page, 'CMS page created', $page->title);

            StorefrontInvalidator::invalidateCms(
                ['cms-pages', 'cms-page:'.$page->slug],
                self::storefrontPathsForSlug($page->slug),
            );

            return $page;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CmsPage $page, array $data): CmsPage
    {
        return DB::transaction(function () use ($page, $data): CmsPage {
            $previousSlug = $page->slug;

            if (! empty($data['slug'])) {
                $data['slug'] = SlugGenerator::unique((string) $data['slug'], 'cms_pages', 'slug', $page->id);
            }

            $nextStatus = $data['status'] ?? $page->status?->value;
            if ($nextStatus === CmsPageStatus::Published->value && $page->published_at === null && empty($data['published_at'])) {
                $data['published_at'] = now();
            }

            $page->update($data);
            $refreshed = $page->refresh();

            $this->appLogs->info($refreshed, 'CMS page updated', $refreshed->title);

            $tags = ['cms-pages', 'cms-page:'.$refreshed->slug];
            $paths = self::storefrontPathsForSlug($refreshed->slug);
            if ($previousSlug !== $refreshed->slug) {
                $tags[] = 'cms-page:'.$previousSlug;
                $paths = [...$paths, ...self::storefrontPathsForSlug($previousSlug)];
            }

            StorefrontInvalidator::invalidateCms($tags, $paths);

            return $refreshed;
        });
    }

    public function delete(CmsPage $page): void
    {
        DB::transaction(function () use ($page): void {
            $slug = $page->slug;
            $this->appLogs->info($page, 'CMS page deleted', $page->title);
            $page->delete();

            StorefrontInvalidator::invalidateCms(
                ['cms-pages', 'cms-page:'.$slug],
                self::storefrontPathsForSlug($slug),
            );
        });
    }

    /**
     * @return list<string>
     */
    private static function storefrontPathsForSlug(string $slug): array
    {
        $paths = ['/pages/'.$slug];

        // Published page with slug "home" drives the storefront homepage.
        if ($slug === 'home') {
            $paths[] = '/';
        }

        return $paths;
    }
}
