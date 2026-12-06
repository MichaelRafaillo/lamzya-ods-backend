<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\ProductVariant;
use App\Services\Admin\AppLogService;
use App\Support\StorefrontInvalidator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(
        private readonly AppLogService $appLogs,
    ) {}

    /**
     * @param  array{search?: string, is_active?: bool|string, is_storefront?: bool|string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = Inventory::query()->orderBy('name');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if (array_key_exists('is_storefront', $filters) && $filters['is_storefront'] !== null && $filters['is_storefront'] !== '') {
            $query->where('is_storefront', filter_var($filters['is_storefront'], FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = (int) ($filters['per_page'] ?? 15);

        return $query->paginate(max(1, min($perPage, 100)));
    }

    /**
     * @return list<array{id: int, name: string, code: string}>
     */
    public function options(): array
    {
        return Inventory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn (Inventory $inventory) => [
                'id' => $inventory->id,
                'name' => $inventory->name,
                'code' => $inventory->code,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Inventory
    {
        return DB::transaction(function () use ($data): Inventory {
            $inventory = Inventory::query()->create($data);

            if ($inventory->is_active) {
                $variantIds = ProductVariant::query()->pluck('id');
                foreach ($variantIds as $variantId) {
                    InventoryStock::query()->firstOrCreate(
                        [
                            'inventory_id' => $inventory->id,
                            'variant_id' => $variantId,
                        ],
                        [
                            'quantity' => 0,
                            'reserved_quantity' => 0,
                            'available_quantity' => 0,
                        ],
                    );
                }
            }

            $this->appLogs->info($inventory, 'Inventory created', $inventory->name);

            if ($inventory->is_active && $inventory->is_storefront) {
                StorefrontInvalidator::invalidateCatalog(['products'], ['/products']);
            }

            return $inventory;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Inventory $inventory, array $data): Inventory
    {
        return DB::transaction(function () use ($inventory, $data): Inventory {
            $wasActive = $inventory->is_active;
            $wasStorefront = $inventory->is_storefront;

            $inventory->update($data);
            $refreshed = $inventory->refresh();

            $this->appLogs->info($refreshed, 'Inventory updated', $refreshed->name);

            if ($wasActive !== $refreshed->is_active || $wasStorefront !== $refreshed->is_storefront) {
                StorefrontInvalidator::invalidateCatalog(['products'], ['/', '/products']);
            }

            return $refreshed;
        });
    }

    public function delete(Inventory $inventory): void
    {
        if ($inventory->stock()->exists()) {
            throw ValidationException::withMessages([
                'inventory' => ['Cannot delete an inventory that has stock records. Deactivate it instead.'],
            ]);
        }

        $wasStorefront = $inventory->is_active && $inventory->is_storefront;

        $this->appLogs->info($inventory, 'Inventory deleted', $inventory->name);
        $inventory->delete();

        if ($wasStorefront) {
            StorefrontInvalidator::invalidateCatalog(['products'], ['/products']);
        }
    }
}
