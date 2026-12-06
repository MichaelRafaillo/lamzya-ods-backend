<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\InventoryTransactionType;
use App\Enums\InventoryTransferStatus;
use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\InventoryTransfer;
use App\Models\InventoryTransferItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Admin\AppLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryTransferService
{
    public function __construct(
        private readonly InventoryTransactionService $inventoryTransactionService,
        private readonly AppLogService $appLogs,
    ) {}

    /**
     * @param  array{search?: string, status?: string, from_inventory_id?: int, to_inventory_id?: int, page?: int, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = InventoryTransfer::query()
            ->with(['fromInventory', 'toInventory', 'creator'])
            ->withCount('items')
            ->withSum('items as total_units', 'quantity')
            ->latest();

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['from_inventory_id'])) {
            $query->where('from_inventory_id', $filters['from_inventory_id']);
        }

        if (! empty($filters['to_inventory_id'])) {
            $query->where('to_inventory_id', $filters['to_inventory_id']);
        }

        if (! empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $like = '%'.$term.'%';

            $query->where(function ($builder) use ($term, $like): void {
                if (ctype_digit($term)) {
                    $builder->where('id', (int) $term);
                }

                $builder->orWhereHas('fromInventory', fn ($q) => $q->where('name', 'like', $like))
                    ->orWhereHas('toInventory', fn ($q) => $q->where('name', 'like', $like))
                    ->orWhereHas('creator', fn ($q) => $q->where('name', 'like', $like));
            });
        }

        $perPage = (int) ($filters['per_page'] ?? 15);
        $page = (int) ($filters['page'] ?? 1);

        return $query->paginate(max(1, min($perPage, 100)), ['*'], 'page', max(1, $page));
    }

    public function loadFull(InventoryTransfer $transfer): InventoryTransfer
    {
        return $transfer->load([
            'fromInventory',
            'toInventory',
            'creator',
            'items.variant.product',
        ]);
    }

    /**
     * @param  array{from_inventory_id: int, to_inventory_id: int, items: list<array{variant_id: int, quantity: int}>}  $data
     */
    public function create(array $data, User $actor): InventoryTransfer
    {
        return DB::transaction(function () use ($data, $actor): InventoryTransfer {
            $this->assertDistinctInventories(
                (int) $data['from_inventory_id'],
                (int) $data['to_inventory_id'],
            );

            $transfer = InventoryTransfer::query()->create([
                'from_inventory_id' => $data['from_inventory_id'],
                'to_inventory_id' => $data['to_inventory_id'],
                'status' => InventoryTransferStatus::Draft,
                'created_by' => $actor->id,
            ]);

            $this->syncItems($transfer, $data['items'] ?? []);

            $this->appLogs->info($transfer, 'Transfer created', null, $actor);

            return $this->loadFull($transfer);
        });
    }

    /**
     * @param  array{from_inventory_id?: int, to_inventory_id?: int, items?: list<array{variant_id: int, quantity: int}>}  $data
     */
    public function update(InventoryTransfer $transfer, array $data): InventoryTransfer
    {
        $this->assertDraft($transfer);

        return DB::transaction(function () use ($transfer, $data): InventoryTransfer {
            $fromId = (int) ($data['from_inventory_id'] ?? $transfer->from_inventory_id);
            $toId = (int) ($data['to_inventory_id'] ?? $transfer->to_inventory_id);
            $this->assertDistinctInventories($fromId, $toId);

            $transfer->update([
                'from_inventory_id' => $fromId,
                'to_inventory_id' => $toId,
            ]);

            if (array_key_exists('items', $data)) {
                $this->syncItems($transfer, $data['items'] ?? []);
            }

            $this->appLogs->info($transfer, 'Transfer updated');

            return $this->loadFull($transfer->refresh());
        });
    }

    public function cancel(InventoryTransfer $transfer): InventoryTransfer
    {
        $this->assertDraft($transfer);

        $transfer->update(['status' => InventoryTransferStatus::Cancelled]);
        $this->appLogs->info($transfer, 'Transfer cancelled');

        return $this->loadFull($transfer->refresh());
    }

    public function approve(InventoryTransfer $transfer, User $actor): InventoryTransfer
    {
        $this->assertDraft($transfer);

        $transfer->load(['items.variant', 'fromInventory', 'toInventory']);

        if ($transfer->items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => ['Transfer must include at least one item.'],
            ]);
        }

        return DB::transaction(function () use ($transfer, $actor): InventoryTransfer {
            foreach ($transfer->items as $item) {
                $this->assertAvailableAtSource(
                    $transfer->fromInventory,
                    $item->variant,
                    $item->quantity,
                );
            }

            foreach ($transfer->items as $item) {
                $this->inventoryTransactionService->applyOnHandChange(
                    $transfer->fromInventory,
                    $item->variant,
                    -$item->quantity,
                    InventoryTransactionType::TransferOut,
                    $transfer,
                    $actor,
                );

                $this->inventoryTransactionService->applyOnHandChange(
                    $transfer->toInventory,
                    $item->variant,
                    $item->quantity,
                    InventoryTransactionType::TransferIn,
                    $transfer,
                    $actor,
                );
            }

            $transfer->update(['status' => InventoryTransferStatus::Approved]);
            $this->appLogs->info($transfer, 'Transfer approved', null, $actor);

            return $this->loadFull($transfer->refresh());
        });
    }

    /**
     * @param  list<array{variant_id: int, quantity: int}>  $items
     */
    private function syncItems(InventoryTransfer $transfer, array $items): void
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => ['At least one transfer item is required.'],
            ]);
        }

        $existingIds = $transfer->items()->pluck('id')->all();
        $keptIds = [];

        foreach ($items as $itemData) {
            $variantId = (int) ($itemData['variant_id'] ?? 0);
            $quantity = (int) ($itemData['quantity'] ?? 0);

            if ($variantId <= 0 || $quantity <= 0) {
                continue;
            }

            ProductVariant::query()->whereKey($variantId)->firstOrFail();

            $item = InventoryTransferItem::query()->updateOrCreate(
                [
                    'inventory_transfer_id' => $transfer->id,
                    'variant_id' => $variantId,
                ],
                ['quantity' => $quantity],
            );

            $keptIds[] = $item->id;
        }

        if ($keptIds === []) {
            throw ValidationException::withMessages([
                'items' => ['At least one valid transfer item is required.'],
            ]);
        }

        $removeIds = array_diff($existingIds, $keptIds);
        if ($removeIds !== []) {
            InventoryTransferItem::query()->whereIn('id', $removeIds)->delete();
        }
    }

    private function assertDraft(InventoryTransfer $transfer): void
    {
        if ($transfer->status !== InventoryTransferStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => ['Only draft transfers can be modified.'],
            ]);
        }
    }

    private function assertDistinctInventories(int $fromId, int $toId): void
    {
        if ($fromId === $toId) {
            throw ValidationException::withMessages([
                'to_inventory_id' => ['Source and destination inventories must differ.'],
            ]);
        }
    }

    private function assertAvailableAtSource(
        Inventory $inventory,
        ProductVariant $variant,
        int $quantity,
    ): void {
        $stock = InventoryStock::query()
            ->where('inventory_id', $inventory->id)
            ->where('variant_id', $variant->id)
            ->first();

        $available = $stock?->available_quantity ?? 0;

        if ($available < $quantity) {
            throw ValidationException::withMessages([
                'items' => [
                    sprintf(
                        'Insufficient available stock for variant %s at source inventory (need %d, have %d).',
                        $variant->sku ?: $variant->title,
                        $quantity,
                        $available,
                    ),
                ],
            ]);
        }
    }
}
