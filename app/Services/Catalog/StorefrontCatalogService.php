<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Enums\CmsPageStatus;
use App\Enums\CollectionSort;
use App\Enums\CollectionStatus;
use App\Enums\ProductStatus;
use App\Enums\VariantStatus;
use App\Http\Resources\Storefront\StorefrontCollectionResource;
use App\Http\Resources\Storefront\StorefrontProductCardResource;
use App\Http\Resources\Storefront\StorefrontProductDetailResource;
use App\Models\CmsPage;
use App\Models\Collection;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\StorefrontCache;
use Illuminate\Database\Eloquent\Builder;

class StorefrontCatalogService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function collections(): array
    {
        return StorefrontCache::remember('catalog', 'collections:list', function (): array {
            $collections = Collection::query()
                ->where('status', CollectionStatus::Active->value)
                ->withCount([
                    'products as active_products_count' => fn (Builder $q) => $q->where('status', ProductStatus::Active->value),
                ])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            return StorefrontCollectionResource::collection($collections)->resolve();
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function collectionBySlug(string $slug): ?array
    {
        return StorefrontCache::rememberNotNull('catalog', 'collection:'.$slug, function () use ($slug): ?array {
            $collection = Collection::query()
                ->where('slug', $slug)
                ->where('status', CollectionStatus::Active->value)
                ->withCount([
                    'products as active_products_count' => fn (Builder $q) => $q->where('status', ProductStatus::Active->value),
                ])
                ->first();

            if (! $collection) {
                return null;
            }

            return (new StorefrontCollectionResource($collection))->resolve();
        });
    }

    /**
     * @param  array{
     *     collection?: string,
     *     category?: string,
     *     search?: string,
     *     min_price?: numeric-string|float|int,
     *     max_price?: numeric-string|float|int,
     *     in_stock?: bool|string,
     *     sort?: string,
     *     page?: int|string,
     *     per_page?: int|string
     * }  $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function products(array $filters = []): array
    {
        $normalized = $this->normalizeProductFilters($filters);
        $cacheKey = 'products:list:'.md5((string) json_encode($normalized));

        return StorefrontCache::remember('catalog', $cacheKey, function () use ($normalized): array {
            $availableStockSub = $this->availableStockSubquery();
            $defaultPriceSub = $this->defaultPriceSubquery();

            $query = Product::query()
                ->select('products.*')
                ->selectSub($availableStockSub, 'storefront_available_quantity')
                ->selectSub($defaultPriceSub, 'storefront_default_price')
                ->where('products.status', ProductStatus::Active->value)
                ->whereHas('variants', fn (Builder $v) => $v->where('status', VariantStatus::Active->value))
                ->with([
                    'collections' => fn ($q) => $q->where('status', CollectionStatus::Active->value)->orderBy('sort_order'),
                    'images',
                    'variants' => fn ($q) => $q
                        ->where('status', VariantStatus::Active->value)
                        ->orderByDesc('is_default')
                        ->orderBy('id'),
                ]);

            if ($normalized['collection'] !== '') {
                $collectionSlug = $normalized['collection'];
                $query->whereHas(
                    'collections',
                    fn (Builder $col) => $col
                        ->where('collections.slug', $collectionSlug)
                        ->where('collections.status', CollectionStatus::Active->value),
                );
            }

            if ($normalized['search'] !== '') {
                $like = '%'.$normalized['search'].'%';
                $query->where(function (Builder $builder) use ($like): void {
                    $builder
                        ->where('products.name', 'like', $like)
                        ->orWhere('products.slug', 'like', $like)
                        ->orWhere('products.description', 'like', $like);
                });
            }

            if ($normalized['min_price'] !== null) {
                $priceSub = $this->defaultPriceSubquery();
                $query->whereRaw('('.$priceSub->toSql().') >= ?', [
                    ...$priceSub->getBindings(),
                    $normalized['min_price'],
                ]);
            }

            if ($normalized['max_price'] !== null) {
                $priceSub = $this->defaultPriceSubquery();
                $query->whereRaw('('.$priceSub->toSql().') <= ?', [
                    ...$priceSub->getBindings(),
                    $normalized['max_price'],
                ]);
            }

            if ($normalized['in_stock'] !== null) {
                $stockSub = $this->availableStockSubquery();
                $operator = $normalized['in_stock'] ? '>' : '<=';
                $query->whereRaw('('.$stockSub->toSql().') '.$operator.' ?', [
                    ...$stockSub->getBindings(),
                    0,
                ]);
            }

            $this->applyProductSort($query, $normalized['sort'], $normalized['collection']);

            $paginator = $query->paginate(
                perPage: $normalized['per_page'],
                page: $normalized['page'],
            );

            return [
                'data' => StorefrontProductCardResource::collection($paginator->getCollection())->resolve(),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ];
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function productBySlug(string $slug): ?array
    {
        return StorefrontCache::rememberNotNull('catalog', 'product:'.$slug, function () use ($slug): ?array {
            $product = Product::query()
                ->where('slug', $slug)
                ->where('status', ProductStatus::Active->value)
                ->with([
                    'collections' => fn ($q) => $q->where('status', CollectionStatus::Active->value)->orderBy('sort_order'),
                    'images',
                    'options.values',
                    'variants' => fn ($q) => $q
                        ->where('status', VariantStatus::Active->value)
                        ->withSum([
                            'inventoryStock as storefront_available_quantity' => fn (Builder $stockQuery) => $stockQuery
                                ->whereHas('inventory', fn (Builder $inv) => $inv
                                    ->where('is_active', true)
                                    ->where('is_storefront', true)),
                        ], 'available_quantity')
                        ->with(['optionValues.option', 'images'])
                        ->orderByDesc('is_default')
                        ->orderBy('id'),
                ])
                ->first();

            if (! $product) {
                return null;
            }

            return (new StorefrontProductDetailResource($product))->resolve();
        });
    }

    /**
     * @return array{products: list<string>, collections: list<string>, cms_pages: list<string>}
     */
    public function slugManifest(): array
    {
        return StorefrontCache::remember('catalog', 'slugs:manifest', function (): array {
            $collections = Collection::query()
                ->where('status', CollectionStatus::Active->value)
                ->orderBy('sort_order')
                ->pluck('slug')
                ->values()
                ->all();

            $products = Product::query()
                ->where('status', ProductStatus::Active->value)
                ->orderByDesc('published_at')
                ->pluck('slug')
                ->values()
                ->all();

            $cmsPages = CmsPage::query()
                ->where('status', CmsPageStatus::Published->value)
                ->orderBy('slug')
                ->pluck('slug')
                ->values()
                ->all();

            return [
                'products' => $products,
                'collections' => $collections,
                'cms_pages' => $cmsPages,
            ];
        });
    }

    /**
     * @return Builder<InventoryStock>
     */
    private function availableStockSubquery(): Builder
    {
        return InventoryStock::query()
            ->selectRaw('COALESCE(SUM(inventory_stock.available_quantity), 0)')
            ->join('product_variants', 'product_variants.id', '=', 'inventory_stock.variant_id')
            ->join('inventories', 'inventories.id', '=', 'inventory_stock.inventory_id')
            ->whereColumn('product_variants.product_id', 'products.id')
            ->where('product_variants.status', VariantStatus::Active->value)
            ->where('inventories.is_active', true)
            ->where('inventories.is_storefront', true);
    }

    /**
     * @return Builder<ProductVariant>
     */
    private function defaultPriceSubquery(): Builder
    {
        return ProductVariant::query()
            ->select('selling_price')
            ->whereColumn('product_variants.product_id', 'products.id')
            ->where('product_variants.status', VariantStatus::Active->value)
            ->orderByDesc('product_variants.is_default')
            ->orderBy('product_variants.id')
            ->limit(1);
    }

    /**
     * @param  Builder<Product>  $query
     */
    private function applyProductSort(Builder $query, string $sort, string $collectionSlug): void
    {
        if ($sort === 'collection' && $collectionSlug !== '') {
            $collection = Collection::query()->where('slug', $collectionSlug)->first();
            $sort = match ($collection?->sort) {
                CollectionSort::TitleAsc => 'title_asc',
                CollectionSort::TitleDesc => 'title_desc',
                CollectionSort::PriceAsc => 'price_asc',
                CollectionSort::PriceDesc => 'price_desc',
                CollectionSort::Newest => 'newest',
                default => 'manual',
            };

            if ($sort === 'manual') {
                $query
                    ->join('collection_product as sort_pivot', 'sort_pivot.product_id', '=', 'products.id')
                    ->join('collections as sort_collection', 'sort_collection.id', '=', 'sort_pivot.collection_id')
                    ->where('sort_collection.slug', $collectionSlug)
                    ->orderBy('sort_pivot.position')
                    ->orderBy('products.id');

                return;
            }
        }

        match ($sort) {
            'price_asc' => $query->orderBy('storefront_default_price')->orderByDesc('products.id'),
            'price_desc' => $query->orderByDesc('storefront_default_price')->orderByDesc('products.id'),
            'title_asc' => $query->orderBy('products.name')->orderByDesc('products.id'),
            'title_desc' => $query->orderByDesc('products.name')->orderByDesc('products.id'),
            default => $query->orderByDesc('products.published_at')->orderByDesc('products.id'),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     collection: string,
     *     search: string,
     *     min_price: float|null,
     *     max_price: float|null,
     *     in_stock: bool|null,
     *     sort: string,
     *     page: int,
     *     per_page: int
     * }
     */
    private function normalizeProductFilters(array $filters): array
    {
        $inStock = null;
        if (array_key_exists('in_stock', $filters) && $filters['in_stock'] !== null && $filters['in_stock'] !== '') {
            $inStock = filter_var($filters['in_stock'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        $sort = (string) ($filters['sort'] ?? 'newest');
        if (! in_array($sort, ['newest', 'price_asc', 'price_desc', 'title_asc', 'title_desc', 'collection'], true)) {
            $sort = 'newest';
        }

        $collection = trim((string) ($filters['collection'] ?? $filters['category'] ?? ''));

        return [
            'collection' => $collection,
            'search' => trim((string) ($filters['search'] ?? '')),
            'min_price' => isset($filters['min_price']) && $filters['min_price'] !== '' ? (float) $filters['min_price'] : null,
            'max_price' => isset($filters['max_price']) && $filters['max_price'] !== '' ? (float) $filters['max_price'] : null,
            'in_stock' => $inStock,
            'sort' => $sort,
            'page' => max(1, (int) ($filters['page'] ?? 1)),
            'per_page' => max(1, min((int) ($filters['per_page'] ?? 16), 60)),
        ];
    }
}
