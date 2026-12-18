<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Product;
use App\Models\User;
use App\Services\Catalog\ProductService;
use Illuminate\Support\Facades\Gate;

class SearchProductsTool implements AiTool
{
    public function __construct(
        private readonly ProductService $products,
    ) {}

    public function name(): string
    {
        return 'search_products';
    }

    public function description(): string
    {
        return 'Search the live product catalog by name or SKU. Returns product id, status, and default variant price/sku.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => [
                    'type' => 'string',
                    'description' => 'Product name or SKU fragment.',
                ],
                'status' => [
                    'type' => 'string',
                    'description' => 'Optional status: draft, active, archived.',
                ],
                'limit' => [
                    'type' => 'integer',
                    'description' => 'Max results (1-15). Default 8.',
                ],
            ],
            'required' => ['search'],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        if (! Gate::forUser($actor)->allows('viewAny', Product::class)) {
            return ['error' => 'Forbidden: you cannot view products.', 'products' => []];
        }

        $limit = max(1, min(15, (int) ($arguments['limit'] ?? 8)));
        $paginator = $this->products->list([
            'search' => trim((string) ($arguments['search'] ?? '')),
            'status' => isset($arguments['status']) ? trim((string) $arguments['status']) : null,
            'per_page' => $limit,
        ]);

        $products = collect($paginator->items())->map(function (Product $product): array {
            $variant = $product->variants->first();

            return [
                'id' => $product->id,
                'name' => $product->name,
                'status' => $product->status?->value ?? (string) $product->status,
                'default_sku' => $variant?->sku,
                'default_price' => $variant !== null ? (float) $variant->price : null,
                'variants_hint' => $product->variants->count(),
            ];
        })->values()->all();

        return [
            'count' => count($products),
            'total_matched' => $paginator->total(),
            'products' => $products,
        ];
    }
}
