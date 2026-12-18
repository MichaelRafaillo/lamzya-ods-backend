<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Enums\CollectionMatch;
use App\Enums\CollectionRuleColumn;
use App\Enums\CollectionRuleOperator;
use App\Enums\CollectionType;
use App\Models\Collection;
use App\Models\CollectionRule;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\StorefrontInvalidator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CollectionMembershipService
{
    /**
     * @param  list<int|array{id: int, position?: int}>  $products
     */
    public function syncManual(Collection $collection, array $products): void
    {
        $sync = [];
        foreach (array_values($products) as $index => $item) {
            $id = is_array($item) ? (int) ($item['id'] ?? 0) : (int) $item;
            if ($id < 1) {
                continue;
            }
            $position = is_array($item) && isset($item['position']) ? (int) $item['position'] : $index;
            $sync[$id] = ['position' => $position];
        }

        $collection->products()->sync($sync);
        $this->invalidate($collection);
    }

    public function syncAutomated(Collection $collection): void
    {
        $ids = $this->matchingProductIds($collection);
        $sync = [];
        foreach ($ids as $index => $id) {
            $sync[$id] = ['position' => $index];
        }

        $collection->products()->sync($sync);
        $this->invalidate($collection);
    }

    public function syncProductAcrossAutomated(Product $product): void
    {
        $automated = Collection::query()
            ->where('type', CollectionType::Automated)
            ->with('rules')
            ->get();

        foreach ($automated as $collection) {
            $matches = $this->productMatches($product, $collection);
            $exists = $collection->products()->where('products.id', $product->id)->exists();

            if ($matches && ! $exists) {
                $max = (int) DB::table('collection_product')
                    ->where('collection_id', $collection->id)
                    ->max('position');
                $collection->products()->attach($product->id, ['position' => $max + 1]);
                $this->invalidate($collection);
            } elseif (! $matches && $exists) {
                $collection->products()->detach($product->id);
                $this->invalidate($collection);
            }
        }
    }

    /**
     * @return list<int>
     */
    public function matchingProductIds(Collection $collection): array
    {
        $query = $this->matchingQuery($collection);

        return $query->orderBy('products.id')->pluck('products.id')->map(fn ($id) => (int) $id)->all();
    }

    public function matchingCount(Collection $collection): int
    {
        return $this->matchingQuery($collection)->count();
    }

    public function productMatches(Product $product, Collection $collection): bool
    {
        if ($collection->rules->isEmpty()) {
            return false;
        }

        return $this->matchingQuery($collection)
            ->where('products.id', $product->id)
            ->exists();
    }

    /**
     * @return Builder<Product>
     */
    public function matchingQuery(Collection $collection): Builder
    {
        $query = Product::query()->select('products.*');
        $rules = $collection->relationLoaded('rules') ? $collection->rules : $collection->rules()->get();

        if ($rules->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        $boolean = $collection->match === CollectionMatch::Any ? 'or' : 'and';

        $query->where(function (Builder $group) use ($rules, $boolean): void {
            foreach ($rules as $rule) {
                $this->applyRule($group, $rule, $boolean);
            }
        });

        return $query;
    }

    private function applyRule(Builder $query, CollectionRule $rule, string $boolean): void
    {
        $column = $rule->column;
        $operator = $rule->operator;
        $value = (string) $rule->value;
        $method = $boolean === 'or' ? 'orWhere' : 'where';

        if ($column === CollectionRuleColumn::ProductTitle) {
            match ($operator) {
                CollectionRuleOperator::Equals => $query->{$method}('products.name', $value),
                CollectionRuleOperator::NotEquals => $query->{$method}('products.name', '!=', $value),
                CollectionRuleOperator::Contains => $query->{$method}('products.name', 'like', '%'.$this->escapeLike($value).'%'),
                CollectionRuleOperator::StartsWith => $query->{$method}('products.name', 'like', $this->escapeLike($value).'%'),
                default => null,
            };

            return;
        }

        if ($column === CollectionRuleColumn::ProductStatus) {
            match ($operator) {
                CollectionRuleOperator::Equals => $query->{$method}('products.status', $value),
                CollectionRuleOperator::NotEquals => $query->{$method}('products.status', '!=', $value),
                default => null,
            };

            return;
        }

        if ($column === CollectionRuleColumn::ProductPrice || $column === CollectionRuleColumn::CompareAtPrice) {
            $priceColumn = $column === CollectionRuleColumn::ProductPrice ? 'selling_price' : 'compare_at_price';
            $sql = '('.$this->defaultVariantColumnSubquery($priceColumn)->toSql().')';
            $bindings = $this->defaultVariantColumnSubquery($priceColumn)->getBindings();
            $numeric = (float) $value;
            $sqlOperator = match ($operator) {
                CollectionRuleOperator::GreaterThan => '>',
                CollectionRuleOperator::LessThan => '<',
                default => '=',
            };
            $query->{$method.'Raw'}($sql.' '.$sqlOperator.' ?', [...$bindings, $numeric]);

            return;
        }

        if ($column === CollectionRuleColumn::InventoryStock) {
            $sql = '('.$this->stockSubquery()->toSql().')';
            $bindings = $this->stockSubquery()->getBindings();
            $numeric = (float) $value;
            $sqlOperator = match ($operator) {
                CollectionRuleOperator::GreaterThan => '>',
                CollectionRuleOperator::LessThan => '<',
                default => '=',
            };
            $query->{$method.'Raw'}($sql.' '.$sqlOperator.' ?', [...$bindings, $numeric]);
        }
    }

    /**
     * @return Builder<ProductVariant>
     */
    private function defaultVariantColumnSubquery(string $column): Builder
    {
        return ProductVariant::query()
            ->select($column)
            ->whereColumn('product_variants.product_id', 'products.id')
            ->orderByDesc('product_variants.is_default')
            ->orderBy('product_variants.id')
            ->limit(1);
    }

    /**
     * @return Builder<InventoryStock>
     */
    private function stockSubquery(): Builder
    {
        return InventoryStock::query()
            ->selectRaw('COALESCE(SUM(inventory_stock.available_quantity), 0)')
            ->join('product_variants', 'product_variants.id', '=', 'inventory_stock.variant_id')
            ->whereColumn('product_variants.product_id', 'products.id');
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function invalidate(Collection $collection): void
    {
        StorefrontInvalidator::invalidateCatalog(
            ['collections', 'products', 'collection:'.$collection->slug],
            ['/', '/collections', '/collections/'.$collection->slug, '/products'],
        );
    }
}
