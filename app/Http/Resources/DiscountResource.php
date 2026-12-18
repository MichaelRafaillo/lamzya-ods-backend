<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Discount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Discount
 */
class DiscountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $collections = $this->whenLoaded('collections', fn () => $this->collections);
        $products = $this->whenLoaded('products', fn () => $this->products);

        $mapTargets = static function ($items, string $role): array {
            if ($items === null || $items === false) {
                return [];
            }

            return $items
                ->filter(fn ($item) => ($item->pivot->role ?? 'applies') === $role)
                ->map(fn ($item): array => [
                    'id' => $item->id,
                    'name' => $item->name ?? $item->title ?? null,
                    'title' => $item->name ?? $item->title ?? null,
                    'image_url' => $item->image_url ?? null,
                    'products_count' => $item->products_count ?? null,
                ])
                ->values()
                ->all();
        };

        return [
            'id' => $this->id,
            'title' => $this->displayTitle(),
            'method' => $this->method?->value,
            'method_label' => $this->method?->label(),
            'class' => $this->class?->value,
            'class_label' => $this->class?->label(),
            'code' => $this->method?->value === 'automatic' || str_starts_with((string) $this->code, '__AUTO__')
                ? null
                : $this->code,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'applies_to' => $this->applies_to?->value,
            'applies_to_label' => $this->applies_to?->label(),
            'customer_eligibility' => $this->customer_eligibility?->value ?? 'all',
            'customer_eligibility_label' => $this->customer_eligibility?->label() ?? 'All customers',
            'customer_segment_ids' => $this->whenLoaded(
                'customerSegments',
                fn () => $this->customerSegments->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ),
            'customer_segments' => $this->whenLoaded(
                'customerSegments',
                fn () => $this->customerSegments->map(fn ($segment) => [
                    'id' => $segment->id,
                    'name' => $segment->name,
                ])->values()->all(),
            ),
            'value' => (float) $this->value,
            'min_subtotal' => $this->min_subtotal !== null ? (float) $this->min_subtotal : null,
            'max_discount_amount' => $this->max_discount_amount !== null ? (float) $this->max_discount_amount : null,
            'once_per_order' => (bool) $this->once_per_order,
            'combines_with_product' => (bool) $this->combines_with_product,
            'combines_with_order' => (bool) $this->combines_with_order,
            'combines_with_shipping' => (bool) $this->combines_with_shipping,
            'bxgy_buy_quantity' => $this->bxgy_buy_quantity,
            'bxgy_get_quantity' => $this->bxgy_get_quantity,
            'bxgy_get_value_type' => $this->bxgy_get_value_type?->value,
            'bxgy_get_value' => $this->bxgy_get_value !== null ? (float) $this->bxgy_get_value : null,
            'usage_limit' => $this->usage_limit,
            'used_count' => $this->used_count,
            'is_active' => (bool) $this->is_active,
            'status' => $this->statusKey(),
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'collection_ids' => $this->whenLoaded(
                'collections',
                fn () => $collections->filter(fn ($item) => ($item->pivot->role ?? 'applies') === 'applies')->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ),
            'product_ids' => $this->whenLoaded(
                'products',
                fn () => $products->filter(fn ($item) => ($item->pivot->role ?? 'applies') === 'applies')->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ),
            'collections' => $this->whenLoaded('collections', fn () => $mapTargets($collections, 'applies')),
            'products' => $this->whenLoaded('products', fn () => $mapTargets($products, 'applies')),
            'buy_collections' => $this->whenLoaded('collections', fn () => $mapTargets($collections, 'buy')),
            'buy_products' => $this->whenLoaded('products', fn () => $mapTargets($products, 'buy')),
            'get_collections' => $this->whenLoaded('collections', fn () => $mapTargets($collections, 'get')),
            'get_products' => $this->whenLoaded('products', fn () => $mapTargets($products, 'get')),
            'summary' => $this->buildSummaryBlurb(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function buildSummaryBlurb(): string
    {
        $parts = [];

        if ($this->class?->value === 'shipping') {
            $parts[] = 'Free shipping';
        } elseif ($this->class?->value === 'bxgy') {
            $parts[] = sprintf(
                'Buy %d get %d',
                (int) ($this->bxgy_buy_quantity ?? 1),
                (int) ($this->bxgy_get_quantity ?? 1),
            );
        } elseif ($this->type?->value === 'percentage') {
            $parts[] = rtrim(rtrim(number_format((float) $this->value, 2, '.', ''), '0'), '.').'% off';
        } else {
            $parts[] = 'E£'.number_format((float) $this->value, 2).' off';
        }

        if ($this->applies_to?->value === 'specific_collections') {
            $count = $this->relationLoaded('collections')
                ? $this->collections->filter(fn ($item) => ($item->pivot->role ?? 'applies') === 'applies')->count()
                : null;
            $parts[] = $count !== null ? "{$count} collections" : 'specific collections';
        } elseif ($this->applies_to?->value === 'specific_products') {
            $count = $this->relationLoaded('products')
                ? $this->products->filter(fn ($item) => ($item->pivot->role ?? 'applies') === 'applies')->count()
                : null;
            $parts[] = $count !== null ? "{$count} products" : 'specific products';
        } elseif ($this->class?->value === 'order') {
            $parts[] = 'entire order';
        }

        if ($this->min_subtotal !== null) {
            $parts[] = 'Minimum purchase of E£'.number_format((float) $this->min_subtotal, 2);
        }

        return implode(' · ', $parts);
    }
}
