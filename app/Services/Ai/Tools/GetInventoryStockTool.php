<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Inventory;
use App\Models\User;
use App\Services\Inventory\InventoryStockService;
use Illuminate\Support\Facades\Gate;

class GetInventoryStockTool implements AiTool
{
    public function __construct(
        private readonly InventoryStockService $stock,
    ) {}

    public function name(): string
    {
        return 'get_inventory_stock';
    }

    public function description(): string
    {
        return 'Get live stock rows for an inventory location id (variant sku, quantity, reserved, available). Caps at 40 rows.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'inventory_id' => [
                    'type' => 'integer',
                    'description' => 'Inventory location id from search_inventories.',
                ],
            ],
            'required' => ['inventory_id'],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        $inventory = Inventory::query()->find((int) ($arguments['inventory_id'] ?? 0));

        if ($inventory === null) {
            return ['error' => 'Inventory not found.', 'stock' => []];
        }

        if (! Gate::forUser($actor)->allows('view', $inventory)) {
            return ['error' => 'Forbidden: you cannot view this inventory.', 'stock' => []];
        }

        $rows = $this->stock->listForInventory($inventory)
            ->take(40)
            ->map(fn ($row) => [
                'variant_id' => $row->variant_id,
                'sku' => $row->variant?->sku,
                'variant_title' => $row->variant?->title,
                'quantity' => $row->quantity,
                'reserved_quantity' => $row->reserved_quantity,
                'available_quantity' => $row->available_quantity,
            ])
            ->values()
            ->all();

        return [
            'inventory_id' => $inventory->id,
            'inventory_name' => $inventory->name,
            'count' => count($rows),
            'stock' => $rows,
        ];
    }
}
