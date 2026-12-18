<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\InventoryStockService;
use Illuminate\Support\Facades\Gate;

class GetProductStockTool implements AiTool
{
    public function __construct(
        private readonly InventoryStockService $stock,
    ) {}

    public function name(): string
    {
        return 'get_product_stock';
    }

    public function description(): string
    {
        return 'Get live inventory stock summary for a product id (on-hand / reserved style totals from InventoryStockService).';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'product_id' => [
                    'type' => 'integer',
                    'description' => 'Product id from search_products.',
                ],
            ],
            'required' => ['product_id'],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        $productId = (int) ($arguments['product_id'] ?? 0);
        $product = Product::query()->find($productId);

        if ($product === null) {
            return ['error' => 'Product not found.', 'stock' => null];
        }

        if (! Gate::forUser($actor)->allows('view', $product)) {
            return ['error' => 'Forbidden: you cannot view this product.', 'stock' => null];
        }

        return [
            'product_id' => $product->id,
            'product_name' => $product->name,
            'stock' => $this->stock->stockSummaryForProduct($product->id),
        ];
    }
}
