<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Models\Category;
use App\Support\MediaStorage;
use App\Support\SlugGenerator;
use App\Support\StorefrontInvalidator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    /**
     * @param  array{search?: string, status?: string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = Category::query()->withCount('products')->orderBy('sort_order')->orderBy('name');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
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
     * @return list<array{id: int, name: string}>
     */
    public function options(): array
    {
        return Category::query()
            ->where('status', 'active')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?UploadedFile $image = null): Category
    {
        return DB::transaction(function () use ($data, $image): Category {
            if (empty($data['slug'])) {
                $data['slug'] = SlugGenerator::unique((string) $data['name'], 'categories');
            } else {
                $data['slug'] = SlugGenerator::unique((string) $data['slug'], 'categories');
            }

            if ($image instanceof UploadedFile) {
                $data['image_path'] = MediaStorage::store($image, 'categories');
            }

            $category = Category::query()->create(Arr::except($data, ['remove_image']));

            StorefrontInvalidator::invalidateCatalog(
                ['categories', 'category:'.$category->slug],
                ['/', '/categories', '/categories/'.$category->slug],
            );

            return $category;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Category $category, array $data, ?UploadedFile $image = null): Category
    {
        return DB::transaction(function () use ($category, $data, $image): Category {
            $previousSlug = $category->slug;

            if (array_key_exists('name', $data) && ! array_key_exists('slug', $data)) {
                $data['slug'] = SlugGenerator::unique((string) $data['name'], 'categories', 'slug', $category->id);
            }

            if (! empty($data['slug'])) {
                $data['slug'] = SlugGenerator::unique((string) $data['slug'], 'categories', 'slug', $category->id);
            }

            if (! empty($data['remove_image']) && $category->image_path) {
                MediaStorage::delete($category->image_path);
                $data['image_path'] = null;
            }

            if ($image instanceof UploadedFile) {
                MediaStorage::delete($category->image_path);
                $data['image_path'] = MediaStorage::store($image, 'categories');
            }

            $category->update(Arr::except($data, ['remove_image']));
            $refreshed = $category->refresh();

            $tags = ['categories', 'products', 'category:'.$refreshed->slug];
            $paths = ['/', '/categories', '/categories/'.$refreshed->slug];
            if ($previousSlug !== $refreshed->slug) {
                $tags[] = 'category:'.$previousSlug;
                $paths[] = '/categories/'.$previousSlug;
            }

            StorefrontInvalidator::invalidateCatalog($tags, $paths);

            return $refreshed;
        });
    }

    public function delete(Category $category): void
    {
        if ($category->products()->exists()) {
            throw ValidationException::withMessages([
                'category' => ['Cannot delete a category that has products.'],
            ]);
        }

        DB::transaction(function () use ($category): void {
            $slug = $category->slug;
            MediaStorage::delete($category->image_path);
            $category->delete();

            StorefrontInvalidator::invalidateCatalog(
                ['categories', 'category:'.$slug],
                ['/', '/categories', '/categories/'.$slug],
            );
        });
    }
}
