<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Models\Category;
use App\Support\SlugGenerator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    /**
     * @param  array{search?: string, status?: string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = Category::query()->orderBy('sort_order')->orderBy('name');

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
    public function create(array $data): Category
    {
        return DB::transaction(function () use ($data): Category {
            if (empty($data['slug'])) {
                $data['slug'] = SlugGenerator::unique($data['name'], 'categories');
            }

            return Category::query()->create($data);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data): Category {
            if (array_key_exists('name', $data) && ! array_key_exists('slug', $data)) {
                $data['slug'] = SlugGenerator::unique($data['name'], 'categories', 'slug', $category->id);
            }

            if (! empty($data['slug'])) {
                $data['slug'] = SlugGenerator::unique($data['slug'], 'categories', 'slug', $category->id);
            }

            $category->update($data);

            return $category->refresh();
        });
    }

    public function delete(Category $category): void
    {
        if ($category->products()->exists()) {
            throw ValidationException::withMessages([
                'category' => ['Cannot delete a category that has products.'],
            ]);
        }

        $category->delete();
    }
}
