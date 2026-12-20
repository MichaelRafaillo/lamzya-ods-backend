<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Enums\CollectionType;
use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Services\Admin\AppLogService;
use App\Services\Inventory\InventoryStockService;
use App\Services\SalesChannels\Catalog\ProductChangeSyncDispatcher;
use App\Support\MediaStorage;
use App\Support\SlugGenerator;
use App\Support\StorefrontInvalidator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function __construct(
        private readonly InventoryStockService $inventoryStockService,
        private readonly AppLogService $appLogs,
        private readonly CollectionMembershipService $collectionMembership,
        private readonly ProductChangeSyncDispatcher $channelSyncDispatcher,
    ) {}

    /**
     * @param  array{search?: string, collection_id?: int|string, status?: string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = Product::query()
            ->with(['collections', 'variants' => fn ($q) => $q->where('is_default', true)])
            ->latest();

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', "%{$search}%"));
            });
        }

        if (! empty($filters['collection_id'])) {
            $query->whereHas('collections', fn ($q) => $q->where('collections.id', $filters['collection_id']));
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $perPage = (int) ($filters['per_page'] ?? 15);

        return $query->paginate(max(1, min($perPage, 100)));
    }

    public function loadFull(Product $product): Product
    {
        return $product->load([
            'collections',
            'options.values',
            'variants.optionValues.option',
            'variants.images',
            'images',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $newImages
     */
    public function create(array $data, array $newImages = []): Product
    {
        return DB::transaction(function () use ($data, $newImages): Product {
            $slugSource = ! empty($data['slug']) ? (string) $data['slug'] : (string) $data['name'];
            $data['slug'] = SlugGenerator::unique($slugSource, 'products');

            $product = Product::query()->create(Arr::only($data, [
                'name',
                'slug',
                'description',
                'brand',
                'status',
                'meta_title',
                'meta_description',
                'published_at',
            ]));

            $this->syncManualCollections($product, $data['collection_ids'] ?? []);

            $valueIdMap = $this->syncOptions($product, $data['options'] ?? []);
            $variants = $this->normalizeVariantsForProductOptions(
                $product,
                $data['variants'] ?? [],
                $valueIdMap,
            );
            $this->syncVariants($product, $variants, $valueIdMap);
            $this->syncProductImages($product, $newImages, $data['remove_image_ids'] ?? []);
            $this->collectionMembership->syncProductAcrossAutomated($product);

            $this->appLogs->info($product, 'Product created', $product->name);

            $loaded = $this->loadFull($product);
            $this->invalidateStorefrontForProduct($loaded);
            $this->channelSyncDispatcher->queueForProduct($loaded);

            return $loaded;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $newImages
     */
    public function update(Product $product, array $data, array $newImages = []): Product
    {
        return DB::transaction(function () use ($product, $data, $newImages): Product {
            $previousSlug = $product->slug;

            if (! empty($data['slug'])) {
                $data['slug'] = SlugGenerator::unique((string) $data['slug'], 'products', 'slug', $product->id);
            }

            $product->update(Arr::only($data, [
                'name',
                'slug',
                'description',
                'brand',
                'status',
                'meta_title',
                'meta_description',
                'published_at',
            ]));

            if (array_key_exists('collection_ids', $data)) {
                $this->syncManualCollections($product, $data['collection_ids'] ?? []);
            }

            $valueIdMap = $this->syncOptions($product, $data['options'] ?? []);
            $variants = $this->normalizeVariantsForProductOptions(
                $product,
                $data['variants'] ?? [],
                $valueIdMap,
            );
            $this->syncVariants($product, $variants, $valueIdMap);
            $this->syncProductImages($product, $newImages, $data['remove_image_ids'] ?? []);
            $this->collectionMembership->syncProductAcrossAutomated($product->refresh());

            $this->appLogs->info($product, 'Product updated', $product->name);

            $loaded = $this->loadFull($product->refresh());
            $this->invalidateStorefrontForProduct($loaded, $previousSlug);
            $this->channelSyncDispatcher->queueForProduct($loaded);

            return $loaded;
        });
    }

    public function delete(Product $product): void
    {
        DB::transaction(function () use ($product): void {
            $slug = $product->slug;
            $collectionSlugs = $product->collections()->pluck('slug')->all();

            foreach ($product->images as $image) {
                $this->deleteStoredPath($image->path);
            }

            $this->appLogs->info($product, 'Product deleted', $product->name);
            $product->delete();

            $tags = ['products', 'product:'.$slug, 'collections'];
            $paths = ['/products', '/products/'.$slug, '/collections'];
            foreach ($collectionSlugs as $collectionSlug) {
                $tags[] = 'collection:'.$collectionSlug;
                $paths[] = '/collections/'.$collectionSlug;
            }

            StorefrontInvalidator::invalidateCatalog($tags, $paths);
        });
    }

    /**
     * @param  list<array<string, mixed>>  $options
     * @return array<string, int> maps client temp keys and existing ids to value ids
     */
    private function syncOptions(Product $product, array $options): array
    {
        $existingOptionIds = $product->options()->pluck('id')->all();
        $keptOptionIds = [];

        $valueIdMap = [];

        foreach ($options as $optionIndex => $optionData) {
            $optionName = trim((string) ($optionData['name'] ?? ''));
            $values = array_values(array_filter(
                $optionData['values'] ?? [],
                fn (array $valueData): bool => trim((string) ($valueData['value'] ?? '')) !== '',
            ));

            if ($optionName === '' || $values === []) {
                continue;
            }

            $optionId = $optionData['id'] ?? null;
            $option = null;

            if ($optionId) {
                $option = ProductOption::query()
                    ->where('product_id', $product->id)
                    ->whereKey($optionId)
                    ->first();
            }

            if (! $option) {
                $option = ProductOption::query()->create([
                    'product_id' => $product->id,
                    'name' => $optionName,
                    'sort_order' => $optionData['sort_order'] ?? $optionIndex,
                ]);
            } else {
                $option->update([
                    'name' => $optionName,
                    'sort_order' => $optionData['sort_order'] ?? $optionIndex,
                ]);
            }

            $keptOptionIds[] = $option->id;

            $existingValueIds = $option->values()->pluck('id')->all();
            $keptValueIds = [];

            foreach ($values as $valueIndex => $valueData) {
                $valueId = $valueData['id'] ?? null;
                $value = null;

                if ($valueId) {
                    $value = ProductOptionValue::query()
                        ->where('product_option_id', $option->id)
                        ->whereKey($valueId)
                        ->first();
                }

                if (! $value) {
                    $value = ProductOptionValue::query()->create([
                        'product_option_id' => $option->id,
                        'value' => $valueData['value'],
                        'sort_order' => $valueData['sort_order'] ?? $valueIndex,
                    ]);
                } else {
                    $value->update([
                        'value' => $valueData['value'],
                        'sort_order' => $valueData['sort_order'] ?? $valueIndex,
                    ]);
                }

                $keptValueIds[] = $value->id;
                $clientKey = $valueData['client_key'] ?? null;
                if ($clientKey) {
                    $valueIdMap[(string) $clientKey] = $value->id;
                }
                $valueIdMap[(string) $value->id] = $value->id;
            }

            $removeValueIds = array_diff($existingValueIds, $keptValueIds);
            if ($removeValueIds !== []) {
                ProductOptionValue::query()->whereIn('id', $removeValueIds)->delete();
            }
        }

        $removeOptionIds = array_diff($existingOptionIds, $keptOptionIds);
        if ($removeOptionIds !== []) {
            ProductOption::query()->whereIn('id', $removeOptionIds)->delete();
        }

        return $valueIdMap;
    }

    /**
     * @param  list<array<string, mixed>>  $variants
     * @param  array<string, int>  $valueIdMap
     * @return list<array<string, mixed>>
     */
    private function normalizeVariantsForProductOptions(
        Product $product,
        array $variants,
        array $valueIdMap,
    ): array {
        $product->load(['options.values']);

        $valueGroups = $product->options
            ->sortBy('sort_order')
            ->map(fn (ProductOption $option) => $option->values->sortBy('sort_order')->pluck('id')->all())
            ->filter(fn (array $ids): bool => $ids !== [])
            ->values()
            ->all();

        if ($valueGroups === []) {
            return $variants;
        }

        $combos = $this->cartesianOptionValueIdCombos($valueGroups);

        $bySignature = [];
        foreach ($variants as $variantData) {
            $optionValueIds = $this->resolveOptionValueIds($variantData, $valueIdMap);
            if ($optionValueIds === []) {
                continue;
            }
            $bySignature[$this->variantOptionValueSignature($optionValueIds)] = $variantData;
        }

        $normalized = [];
        foreach ($combos as $index => $optionValueIds) {
            $signature = $this->variantOptionValueSignature($optionValueIds);
            if (isset($bySignature[$signature])) {
                $normalized[] = [
                    ...$bySignature[$signature],
                    'option_value_ids' => $optionValueIds,
                    'is_default' => $index === 0,
                ];

                continue;
            }

            $normalized[] = [
                'option_value_ids' => $optionValueIds,
                'sku' => '',
                'barcode' => null,
                'selling_price' => 0,
                'cost_price' => 0,
                'weight' => null,
                'status' => 'active',
                'is_default' => $index === 0,
            ];
        }

        return $normalized;
    }

    /**
     * @param  list<list<int>>  $valueGroups
     * @return list<list<int>>
     */
    private function cartesianOptionValueIdCombos(array $valueGroups): array
    {
        $result = [[]];

        foreach ($valueGroups as $group) {
            $next = [];
            foreach ($result as $partial) {
                foreach ($group as $valueId) {
                    $next[] = [...$partial, $valueId];
                }
            }
            $result = $next;
        }

        return $result;
    }

    /**
     * @param  list<int>  $optionValueIds
     */
    private function variantOptionValueSignature(array $optionValueIds): string
    {
        $ids = $optionValueIds;
        sort($ids);

        return implode('|', $ids);
    }

    /**
     * @param  list<array<string, mixed>>  $variants
     * @param  array<string, int>  $valueIdMap
     */
    private function syncVariants(Product $product, array $variants, array $valueIdMap): void
    {
        if ($variants === []) {
            throw ValidationException::withMessages([
                'variants' => ['At least one variant is required.'],
            ]);
        }

        $existingVariantIds = $product->variants()->pluck('id')->all();
        $keptVariantIds = [];
        $defaultIndexes = [];

        foreach ($variants as $index => $variantData) {
            if (! empty($variantData['is_default'])) {
                $defaultIndexes[] = $index;
            }
        }

        if ($defaultIndexes === []) {
            $defaultIndexes = [0];
        }

        $defaultIndex = $defaultIndexes[0];

        foreach ($variants as $index => $variantData) {
            $variantId = $variantData['id'] ?? null;
            $variant = null;

            if ($variantId) {
                $variant = ProductVariant::query()
                    ->where('product_id', $product->id)
                    ->whereKey($variantId)
                    ->first();
            }

            $optionValueIds = $this->resolveOptionValueIds($variantData, $valueIdMap);
            $this->assertOptionValuesBelongToProduct($product, $optionValueIds);
            $this->assertOneValuePerOption($optionValueIds);

            $payload = [
                'title' => $this->resolveVariantTitle($product, $variantData, $optionValueIds),
                'sku' => $variantData['sku'],
                'barcode' => $variantData['barcode'] ?? null,
                'selling_price' => $variantData['selling_price'] ?? 0,
                'compare_at_price' => array_key_exists('compare_at_price', $variantData)
                    ? $variantData['compare_at_price']
                    : ($variant?->compare_at_price),
                'cost_price' => $variantData['cost_price'] ?? 0,
                'weight' => $variantData['weight'] ?? null,
                'is_default' => $index === $defaultIndex,
                'status' => $variantData['status'] ?? 'active',
            ];

            if (! $variant) {
                $variant = ProductVariant::query()->create([
                    'product_id' => $product->id,
                    ...$payload,
                ]);
                $this->inventoryStockService->ensureRowsForVariant($variant);
            } else {
                $variant->update($payload);
            }

            $keptVariantIds[] = $variant->id;

            $variant->optionValues()->sync($optionValueIds);
        }

        $removeVariantIds = array_diff($existingVariantIds, $keptVariantIds);
        if ($removeVariantIds !== []) {
            ProductVariant::query()->whereIn('id', $removeVariantIds)->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $variantData
     * @param  list<int>  $optionValueIds
     */
    private function resolveVariantTitle(Product $product, array $variantData, array $optionValueIds): string
    {
        $fromOptions = $this->generateVariantTitleFromOptionValues($product, $optionValueIds);
        if ($fromOptions !== null) {
            return $fromOptions;
        }

        $title = trim((string) ($variantData['title'] ?? ''));
        if ($title !== '') {
            return $title;
        }

        $productName = trim($product->name);

        return $productName !== '' ? $productName : 'Default';
    }

    /**
     * @param  list<int>  $optionValueIds
     */
    private function assertOneValuePerOption(array $optionValueIds): void
    {
        if ($optionValueIds === []) {
            return;
        }

        $values = ProductOptionValue::query()
            ->whereIn('id', $optionValueIds)
            ->get(['id', 'product_option_id']);

        $byOption = [];
        foreach ($values as $value) {
            $byOption[$value->product_option_id][] = $value->id;
        }

        foreach ($byOption as $optionValues) {
            if (count($optionValues) > 1) {
                throw ValidationException::withMessages([
                    'variants' => ['Each variant may only include one value per option.'],
                ]);
            }
        }
    }

    /**
     * @param  list<int>  $optionValueIds
     */
    private function generateVariantTitleFromOptionValues(Product $product, array $optionValueIds): ?string
    {
        if ($optionValueIds === []) {
            return null;
        }

        $values = ProductOptionValue::query()
            ->whereIn('id', $optionValueIds)
            ->whereHas('option', fn ($q) => $q->where('product_id', $product->id))
            ->with('option')
            ->get()
            ->sortBy(fn (ProductOptionValue $value) => sprintf(
                '%05d-%05d',
                $value->option?->sort_order ?? 0,
                $value->sort_order,
            ))
            ->values();

        if ($values->isEmpty()) {
            return null;
        }

        return $values->pluck('value')->map(fn ($v) => trim((string) $v))->filter()->implode(' / ');
    }

    /**
     * @param  array<string, mixed>  $variantData
     * @param  array<string, int>  $valueIdMap
     * @return list<int>
     */
    private function resolveOptionValueIds(array $variantData, array $valueIdMap): array
    {
        $ids = [];

        foreach ($variantData['option_value_ids'] ?? [] as $rawId) {
            $key = (string) $rawId;
            if (isset($valueIdMap[$key])) {
                $ids[] = $valueIdMap[$key];
            } elseif (is_numeric($rawId)) {
                $ids[] = (int) $rawId;
            }
        }

        foreach ($variantData['option_value_client_keys'] ?? [] as $clientKey) {
            if (isset($valueIdMap[(string) $clientKey])) {
                $ids[] = $valueIdMap[(string) $clientKey];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<int>  $optionValueIds
     */
    private function assertOptionValuesBelongToProduct(Product $product, array $optionValueIds): void
    {
        if ($optionValueIds === []) {
            return;
        }

        $count = ProductOptionValue::query()
            ->whereIn('id', $optionValueIds)
            ->whereHas('option', fn ($q) => $q->where('product_id', $product->id))
            ->count();

        if ($count !== count($optionValueIds)) {
            throw ValidationException::withMessages([
                'variants' => ['One or more option values do not belong to this product.'],
            ]);
        }
    }

    /**
     * @param  list<UploadedFile>  $newImages
     * @param  list<int>  $removeImageIds
     */
    private function syncProductImages(Product $product, array $newImages, array $removeImageIds): void
    {
        if ($removeImageIds !== []) {
            $images = ProductImage::query()
                ->where('product_id', $product->id)
                ->whereIn('id', $removeImageIds)
                ->get();

            foreach ($images as $image) {
                $this->deleteStoredPath($image->path);
                $image->delete();
            }
        }

        $sortBase = (int) ProductImage::query()->where('product_id', $product->id)->max('sort_order');

        foreach ($newImages as $offset => $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $path = MediaStorage::store($file, 'products');
            ProductImage::query()->create([
                'product_id' => $product->id,
                'path' => $path,
                'sort_order' => $sortBase + $offset + 1,
                'is_primary' => $product->images()->count() === 0 && $offset === 0,
            ]);
        }
    }

    private function deleteStoredPath(?string $path): void
    {
        MediaStorage::delete($path);
    }

    private function invalidateStorefrontForProduct(Product $product, ?string $previousSlug = null): void
    {
        $tags = ['products', 'product:'.$product->slug];
        $paths = ['/', '/products', '/products/'.$product->slug];

        if ($previousSlug && $previousSlug !== $product->slug) {
            $tags[] = 'product:'.$previousSlug;
            $paths[] = '/products/'.$previousSlug;
        }

        $collections = $product->relationLoaded('collections')
            ? $product->collections
            : $product->collections()->get(['slug']);

        foreach ($collections as $collection) {
            if ($collection->slug) {
                $tags[] = 'collection:'.$collection->slug;
                $paths[] = '/collections/'.$collection->slug;
            }
        }

        StorefrontInvalidator::invalidateCatalog($tags, $paths);
    }

    /**
     * @param  list<int|string>  $collectionIds
     */
    private function syncManualCollections(Product $product, array $collectionIds): void
    {
        $manualIds = Collection::query()
            ->where('type', CollectionType::Manual)
            ->whereIn('id', array_map('intval', $collectionIds))
            ->pluck('id')
            ->all();

        $automatedIds = $product->collections()
            ->where('type', CollectionType::Automated)
            ->pluck('collections.id')
            ->all();

        $sync = [];
        foreach ([...$manualIds, ...$automatedIds] as $id) {
            $sync[(int) $id] = ['position' => 0];
        }

        $product->collections()->sync($sync);
    }
}
