<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\InventoryTransactionType;
use App\Enums\InventoryTransferStatus;
use App\Models\Inventory;
use App\Models\InventoryPurchase;
use App\Models\InventoryPurchaseItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Admin\AppLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryPurchaseService
{
    public function __construct(
        private readonly InventoryTransactionService $inventoryTransactionService,
        private readonly AppLogService $appLogs,
    ) {}

    /**
     * @param  array{search?: string, status?: string, inventory_id?: int, page?: int, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = InventoryPurchase::query()
            ->with(['inventory', 'creator'])
            ->withCount('items')
            ->withSum('items as total_units', 'quantity')
            ->latest();

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['inventory_id'])) {
            $query->where('inventory_id', $filters['inventory_id']);
        }

        if (! empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $like = '%'.$term.'%';

            $query->where(function ($builder) use ($term, $like): void {
                if (ctype_digit($term)) {
                    $builder->where('id', (int) $term);
                }

                $builder->orWhere('reference', 'like', $like)
                    ->orWhere('notes', 'like', $like)
                    ->orWhereHas('inventory', fn ($q) => $q->where('name', 'like', $like))
                    ->orWhereHas('creator', fn ($q) => $q->where('name', 'like', $like));
            });
        }

        $perPage = (int) ($filters['per_page'] ?? 15);
        $page = (int) ($filters['page'] ?? 1);

        return $query->paginate(max(1, min($perPage, 100)), ['*'], 'page', max(1, $page));
    }

    public function loadFull(InventoryPurchase $purchase): InventoryPurchase
    {
        return $purchase->load([
            'inventory',
            'creator',
            'items.variant.product',
        ]);
    }

    /**
     * @param  array{inventory_id: int, reference?: string|null, notes?: string|null, items: list<array{variant_id: int, quantity: int}>}  $data
     */
    public function create(array $data, User $actor): InventoryPurchase
    {
        return DB::transaction(function () use ($data, $actor): InventoryPurchase {
            Inventory::query()->whereKey($data['inventory_id'])->firstOrFail();

            $purchase = InventoryPurchase::query()->create([
                'inventory_id' => $data['inventory_id'],
                'status' => InventoryTransferStatus::Draft,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->syncItems($purchase, $data['items'] ?? []);

            $this->appLogs->info($purchase, 'Purchase created', $purchase->reference, $actor);

            return $this->loadFull($purchase);
        });
    }

    /**
     * @param  array{inventory_id?: int, reference?: string|null, notes?: string|null, items?: list<array{variant_id: int, quantity: int}>}  $data
     */
    public function update(InventoryPurchase $purchase, array $data): InventoryPurchase
    {
        $this->assertDraft($purchase);

        return DB::transaction(function () use ($purchase, $data): InventoryPurchase {
            if (isset($data['inventory_id'])) {
                Inventory::query()->whereKey($data['inventory_id'])->firstOrFail();
            }

            $purchase->update([
                'inventory_id' => $data['inventory_id'] ?? $purchase->inventory_id,
                'reference' => array_key_exists('reference', $data) ? $data['reference'] : $purchase->reference,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $purchase->notes,
            ]);

            if (array_key_exists('items', $data)) {
                $this->syncItems($purchase, $data['items'] ?? []);
            }

            $this->appLogs->info($purchase, 'Purchase updated', $purchase->reference);

            return $this->loadFull($purchase->refresh());
        });
    }

    public function cancel(InventoryPurchase $purchase): InventoryPurchase
    {
        $this->assertDraft($purchase);

        $purchase->update(['status' => InventoryTransferStatus::Cancelled]);
        $this->appLogs->info($purchase, 'Purchase cancelled', $purchase->reference);

        return $this->loadFull($purchase->refresh());
    }

    public function receive(InventoryPurchase $purchase, User $actor): InventoryPurchase
    {
        $this->assertDraft($purchase);

        $purchase->load(['items.variant', 'inventory']);

        if ($purchase->items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => ['Purchase must include at least one item.'],
            ]);
        }

        return DB::transaction(function () use ($purchase, $actor): InventoryPurchase {
            foreach ($purchase->items as $item) {
                $this->inventoryTransactionService->applyOnHandChange(
                    $purchase->inventory,
                    $item->variant,
                    $item->quantity,
                    InventoryTransactionType::Purchase,
                    $purchase,
                    $actor,
                );
            }

            $purchase->update(['status' => InventoryTransferStatus::Approved]);
            $this->appLogs->info($purchase, 'Purchase received', $purchase->reference, $actor);

            return $this->loadFull($purchase->refresh());
        });
    }

    /**
     * @param  list<array{variant_id: int, quantity: int}>  $items
     */
    private function syncItems(InventoryPurchase $purchase, array $items): void
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => ['At least one purchase item is required.'],
            ]);
        }

        $existingIds = $purchase->items()->pluck('id')->all();
        $keptIds = [];

        foreach ($items as $itemData) {
            $variantId = (int) ($itemData['variant_id'] ?? 0);
            $quantity = (int) ($itemData['quantity'] ?? 0);

            if ($variantId <= 0 || $quantity <= 0) {
                continue;
            }

            ProductVariant::query()->whereKey($variantId)->firstOrFail();

            $item = InventoryPurchaseItem::query()->updateOrCreate(
                [
                    'inventory_purchase_id' => $purchase->id,
                    'variant_id' => $variantId,
                ],
                ['quantity' => $quantity],
            );

            $keptIds[] = $item->id;
        }

        if ($keptIds === []) {
            throw ValidationException::withMessages([
                'items' => ['At least one valid purchase item is required.'],
            ]);
        }

        $removeIds = array_diff($existingIds, $keptIds);
        if ($removeIds !== []) {
            InventoryPurchaseItem::query()->whereIn('id', $removeIds)->delete();
        }
    }

    private function assertDraft(InventoryPurchase $purchase): void
    {
        if ($purchase->status !== InventoryTransferStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => ['Only draft purchases can be modified.'],
            ]);
        }
    }
}
