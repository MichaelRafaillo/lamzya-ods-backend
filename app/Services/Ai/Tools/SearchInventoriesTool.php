<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Inventory;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\Gate;

class SearchInventoriesTool implements AiTool
{
    public function __construct(
        private readonly InventoryService $inventories,
    ) {}

    public function name(): string
    {
        return 'search_inventories';
    }

    public function description(): string
    {
        return 'List live inventory locations/warehouses (id, name, storefront flag, active).';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => ['type' => 'string'],
                'limit' => ['type' => 'integer'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        if (! Gate::forUser($actor)->allows('viewAny', Inventory::class)) {
            return ['error' => 'Forbidden: you cannot view inventories.', 'inventories' => []];
        }

        $limit = max(1, min(20, (int) ($arguments['limit'] ?? 15)));
        $paginator = $this->inventories->list([
            'search' => isset($arguments['search']) ? trim((string) $arguments['search']) : '',
            'per_page' => $limit,
        ]);

        $rows = collect($paginator->items())->map(fn (Inventory $inventory) => [
            'id' => $inventory->id,
            'name' => $inventory->name,
            'code' => $inventory->code ?? null,
            'is_active' => (bool) ($inventory->is_active ?? true),
            'is_storefront' => (bool) ($inventory->is_storefront ?? false),
        ])->values()->all();

        return [
            'count' => count($rows),
            'total_matched' => $paginator->total(),
            'inventories' => $rows,
        ];
    }
}
