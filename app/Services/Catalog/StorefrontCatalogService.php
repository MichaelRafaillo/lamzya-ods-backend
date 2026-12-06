<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Enums\CategoryStatus;
use App\Enums\CmsPageStatus;
use App\Enums\ProductStatus;
use App\Enums\VariantStatus;
use App\Http\Resources\Storefront\StorefrontCategoryResource;
use App\Http\Resources\Storefront\StorefrontProductCardResource;
use App\Http\Resources\Storefront\StorefrontProductDetailResource;
use App\Models\Category;
use App\Models\CmsPage;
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
    public function categories(): array
    {
        return StorefrontCache::remember('catalog', 'categories:list', function (): array {
            $categories = Category::query()
                ->where('status', CategoryStatus::Active->value)
                ->withCount([
                    'products as active_products_count' => fn (Builder $q) => $q->where('status', ProductStatus::Active->value),
                ])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            return StorefrontCategoryResource::collection($categories)->resolve();
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function categoryBySlug(string $slug): ?array
    {
        return StorefrontCache::rememberNotNull('catalog', 'category:'.$slug, function () use ($slug): ?array {
            $category = Category::query()
                ->where('slug', $slug)
                ->where('status', CategoryStatus::Active->value)
                ->withCount([
                    'products as active_products_count' => fn (Builder $q) => $q->where('status', ProductStatus::Active->value),
                ])
                ->first();

            if (! $category) {
                return null;
            }

            return (new StorefrontCategoryResource($category))->resolve();
        });
    }

    /**
     * @param  array{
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
                ->whereHas('category', fn (Builder $cat) => $cat->where('status', CategoryStatus::Active->value))
                ->whereHas('variants', fn (Builder $v) => $v->where('status', VariantStatus::Active->value))
                ->with([
                    'category:id,name,slug',
                    'images',
                    'variants' => fn ($q) => $q
                        ->where('status', VariantStatus::Active->value)
                        ->orderByDesc('is_default')
                        ->orderBy('id'),
                ]);

            if ($normalized['category'] !== '') {
                $categorySlug = $normalized['category'];
                $query->whereHas('category', fn (Builder $cat) => $cat->where('slug', $categorySlug));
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

            match ($normalized['sort']) {
                'price_asc' => $query->orderBy('storefront_default_price')->orderByDesc('products.id'),
                'price_desc' => $query->orderByDesc('storefront_default_price')->orderByDesc('products.id'),
                default => $query->orderByDesc('products.published_at')->orderByDesc('products.id'),
            };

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
                ->whereHas('category', fn (Builder $cat) => $cat->where('status', CategoryStatus::Active->value))
                ->with([
                    'category:id,name,slug',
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
     * @return array{products: list<string>, categories: list<string>, cms_pages: list<string>}
     */
    public function slugManifest(): array
    {
        return StorefrontCache::remember('catalog', 'slugs:manifest', function (): array {
            $categories = Category::query()
                ->where('status', CategoryStatus::Active->value)
                ->orderBy('sort_order')
                ->pluck('slug')
                ->values()
                ->all();

            $products = Product::query()
                ->where('status', ProductStatus::Active->value)
                ->whereHas('category', fn (Builder $cat) => $cat->where('status', CategoryStatus::Active->value))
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
                'categories' => $categories,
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
     * @param  array<string, mixed>  $filters
     * @return array{
     *     category: string,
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
        if (! in_array($sort, ['newest', 'price_asc', 'price_desc'], true)) {
            $sort = 'newest';
        }

        return [
            'category' => trim((string) ($filters['category'] ?? '')),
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
