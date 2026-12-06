<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\InventoryTransactionType;
use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\InventoryTransaction;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Admin\AppLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class InventoryStockService
{
    public function __construct(
        private readonly InventoryTransactionService $inventoryTransactionService,
        private readonly AppLogService $appLogs,
    ) {}

    /**
     * @return Collection<int, InventoryStock>
     */
    public function listForInventory(Inventory $inventory): Collection
    {
        return InventoryStock::query()
            ->where('inventory_id', $inventory->id)
            ->with(['variant.product'])
            ->orderBy('variant_id')
            ->get();
    }

    /**
     * @param  array{variant_id?: int, type?: string, from?: string, to?: string, per_page?: int}  $filters
     */
    public function listTransactions(Inventory $inventory, array $filters = []): LengthAwarePaginator
    {
        $query = InventoryTransaction::query()
            ->where('inventory_id', $inventory->id)
            ->with(['variant.product', 'user'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($filters['variant_id'])) {
            $query->where('variant_id', $filters['variant_id']);
        }

        if (! empty($filters['type']) && in_array($filters['type'], InventoryTransactionType::values(), true)) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        $perPage = (int) ($filters['per_page'] ?? 15);

        return $query->paginate(max(1, min($perPage, 100)));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function stockSummaryForProduct(int $productId): array
    {
        $rows = InventoryStock::query()
            ->whereHas('variant', fn ($query) => $query->where('product_id', $productId))
            ->with(['inventory', 'variant'])
            ->get();

        $byVariant = [];

        foreach ($rows as $row) {
            $variantId = $row->variant_id;

            if (! isset($byVariant[$variantId])) {
                $byVariant[$variantId] = [
                    'variant_id' => $variantId,
                    'variant_title' => $row->variant?->title,
                    'sku' => $row->variant?->sku,
                    'total_quantity' => 0,
                    'total_available' => 0,
                    'by_inventory' => [],
                ];
            }

            $byVariant[$variantId]['total_quantity'] += $row->quantity;
            $byVariant[$variantId]['total_available'] += $row->available_quantity;
            $byVariant[$variantId]['by_inventory'][] = [
                'inventory_id' => $row->inventory_id,
                'inventory_name' => $row->inventory?->name,
                'quantity' => $row->quantity,
                'reserved_quantity' => $row->reserved_quantity,
                'available_quantity' => $row->available_quantity,
            ];
        }

        return array_values($byVariant);
    }

    public function ensureRowsForVariant(ProductVariant $variant): void
    {
        $inventoryIds = Inventory::query()->where('is_active', true)->pluck('id');

        foreach ($inventoryIds as $inventoryId) {
            InventoryStock::query()->firstOrCreate(
                [
                    'inventory_id' => $inventoryId,
                    'variant_id' => $variant->id,
                ],
                [
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                    'available_quantity' => 0,
                ],
            );
        }
    }

    public function ensureRowsForAllVariants(): void
    {
        ProductVariant::query()->each(fn (ProductVariant $variant) => $this->ensureRowsForVariant($variant));
    }

    /**
     * @param  array{quantity: int}  $data
     */
    public function updateQuantity(
        Inventory $inventory,
        ProductVariant $variant,
        array $data,
        ?User $actor = null,
    ): InventoryStock {
        $stock = $this->inventoryTransactionService->setOnHandQuantity(
            $inventory,
            $variant,
            max(0, (int) $data['quantity']),
            $actor,
        );

        $this->appLogs->info(
            $inventory,
            'Stock quantity set',
            "Variant #{$variant->id} → {$stock->quantity}",
            $actor,
            ['variant_id' => $variant->id, 'quantity' => $stock->quantity],
        );

        return $stock;
    }

    public function adjustByDelta(
        Inventory $inventory,
        ProductVariant $variant,
        int $quantityDelta,
        ?User $actor = null,
    ): InventoryStock {
        $stock = DB::transaction(fn (): InventoryStock => $this->inventoryTransactionService->applyOnHandChange(
            $inventory,
            $variant,
            $quantityDelta,
            InventoryTransactionType::Adjustment,
            null,
            $actor,
        ));

        $this->appLogs->info(
            $inventory,
            'Stock adjusted',
            "Variant #{$variant->id} by {$quantityDelta}",
            $actor,
            ['variant_id' => $variant->id, 'delta' => $quantityDelta],
        );

        return $stock;
    }

    /**
     * @param  array{reserved_quantity: int}  $data
     */
    public function updateReservedQuantity(
        Inventory $inventory,
        ProductVariant $variant,
        array $data,
        ?User $actor = null,
    ): InventoryStock {
        $stock = $this->inventoryTransactionService->setReservedQuantity(
            $inventory,
            $variant,
            max(0, (int) $data['reserved_quantity']),
            $actor,
        );

        $this->appLogs->info(
            $inventory,
            'Reserved quantity updated',
            "Variant #{$variant->id} → {$stock->reserved_quantity}",
            $actor,
            ['variant_id' => $variant->id, 'reserved_quantity' => $stock->reserved_quantity],
        );

        return $stock;
    }
}
