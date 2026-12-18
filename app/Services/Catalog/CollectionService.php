<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Enums\CollectionMatch;
use App\Enums\CollectionSort;
use App\Enums\CollectionType;
use App\Models\Collection;
use App\Models\CollectionRule;
use App\Support\MediaStorage;
use App\Support\SlugGenerator;
use App\Support\StorefrontInvalidator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CollectionService
{
    public function __construct(
        private readonly CollectionMembershipService $membership,
    ) {}

    /**
     * @param  array{search?: string, status?: string, type?: string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = Collection::query()
            ->withCount('products')
            ->orderBy('sort_order')
            ->orderBy('name');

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

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        $perPage = (int) ($filters['per_page'] ?? 15);

        return $query->paginate(max(1, min($perPage, 100)));
    }

    /**
     * @return list<array{id: int, name: string, type: string}>
     */
    public function options(): array
    {
        return Collection::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'type'])
            ->map(fn (Collection $collection) => [
                'id' => $collection->id,
                'name' => $collection->name,
                'type' => $collection->type?->value ?? CollectionType::Manual->value,
            ])
            ->all();
    }

    public function loadFull(Collection $collection): Collection
    {
        return $collection->load([
            'rules',
            'products:id,name,slug,status',
        ])->loadCount('products');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?UploadedFile $image = null): Collection
    {
        return DB::transaction(function () use ($data, $image): Collection {
            if (empty($data['slug'])) {
                $data['slug'] = SlugGenerator::unique((string) $data['name'], 'collections');
            } else {
                $data['slug'] = SlugGenerator::unique((string) $data['slug'], 'collections');
            }

            if ($image instanceof UploadedFile) {
                $data['image_path'] = MediaStorage::store($image, 'collections');
            }

            $collection = Collection::query()->create(Arr::except($data, [
                'remove_image',
                'product_ids',
                'products',
                'rules',
                'image',
            ]));

            $this->syncRules($collection, $data['rules'] ?? []);
            $this->syncMembership($collection, $data);

            StorefrontInvalidator::invalidateCatalog(
                ['collections', 'collection:'.$collection->slug],
                ['/', '/collections', '/collections/'.$collection->slug],
            );

            return $this->loadFull($collection->refresh());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Collection $collection, array $data, ?UploadedFile $image = null): Collection
    {
        return DB::transaction(function () use ($collection, $data, $image): Collection {
            $previousSlug = $collection->slug;

            if (array_key_exists('name', $data) && ! array_key_exists('slug', $data)) {
                $data['slug'] = SlugGenerator::unique((string) $data['name'], 'collections', 'slug', $collection->id);
            }

            if (! empty($data['slug'])) {
                $data['slug'] = SlugGenerator::unique((string) $data['slug'], 'collections', 'slug', $collection->id);
            }

            if (! empty($data['remove_image']) && $collection->image_path) {
                MediaStorage::delete($collection->image_path);
                $data['image_path'] = null;
            }

            if ($image instanceof UploadedFile) {
                MediaStorage::delete($collection->image_path);
                $data['image_path'] = MediaStorage::store($image, 'collections');
            }

            $collection->update(Arr::except($data, [
                'remove_image',
                'product_ids',
                'products',
                'rules',
                'image',
            ]));

            if (array_key_exists('rules', $data)) {
                $this->syncRules($collection, $data['rules'] ?? []);
            }

            $this->syncMembership($collection->refresh()->load('rules'), $data);

            $refreshed = $this->loadFull($collection->refresh());

            $tags = ['collections', 'products', 'collection:'.$refreshed->slug];
            $paths = ['/', '/collections', '/collections/'.$refreshed->slug];
            if ($previousSlug !== $refreshed->slug) {
                $tags[] = 'collection:'.$previousSlug;
                $paths[] = '/collections/'.$previousSlug;
            }

            StorefrontInvalidator::invalidateCatalog($tags, $paths);

            return $refreshed;
        });
    }

    public function delete(Collection $collection): void
    {
        DB::transaction(function () use ($collection): void {
            $slug = $collection->slug;
            MediaStorage::delete($collection->image_path);
            $collection->products()->detach();
            $collection->delete();

            StorefrontInvalidator::invalidateCatalog(
                ['collections', 'products', 'collection:'.$slug],
                ['/', '/collections', '/collections/'.$slug],
            );
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function previewCount(array $payload): int
    {
        $collection = new Collection([
            'match' => $payload['match'] ?? CollectionMatch::All->value,
            'type' => CollectionType::Automated->value,
            'sort' => CollectionSort::Newest->value,
        ]);
        $collection->setRelation('rules', collect($payload['rules'] ?? [])->map(
            fn (array $rule, int $index) => new CollectionRule([
                'column' => $rule['column'] ?? '',
                'operator' => $rule['operator'] ?? '',
                'value' => (string) ($rule['value'] ?? ''),
                'sort_order' => $index,
            ]),
        ));

        return $this->membership->matchingCount($collection);
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     */
    private function syncRules(Collection $collection, array $rules): void
    {
        $collection->rules()->delete();

        foreach (array_values($rules) as $index => $rule) {
            if (! is_array($rule) || empty($rule['column']) || empty($rule['operator'])) {
                continue;
            }

            $collection->rules()->create([
                'column' => $rule['column'],
                'operator' => $rule['operator'],
                'value' => (string) ($rule['value'] ?? ''),
                'sort_order' => $rule['sort_order'] ?? $index,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncMembership(Collection $collection, array $data): void
    {
        if ($collection->isAutomated()) {
            if ($collection->rules()->count() === 0) {
                throw ValidationException::withMessages([
                    'rules' => ['Automated collections need at least one condition.'],
                ]);
            }
            $this->membership->syncAutomated($collection->load('rules'));

            return;
        }

        $products = $data['products'] ?? $data['product_ids'] ?? null;
        if ($products === null) {
            return;
        }

        $this->membership->syncManual($collection, is_array($products) ? $products : []);
    }
}
