<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\InventoryTransactionType;
use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\InventoryTransaction;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\StorefrontInvalidator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryTransactionService
{
    public function applyOnHandChange(
        Inventory $inventory,
        ProductVariant $variant,
        int $signedQty,
        InventoryTransactionType $type,
        ?Model $reference,
        ?User $actor,
    ): InventoryStock {
        if ($signedQty === 0) {
            throw ValidationException::withMessages([
                'quantity' => ['Quantity change cannot be zero.'],
            ]);
        }

        return DB::transaction(function () use (
            $inventory,
            $variant,
            $signedQty,
            $type,
            $reference,
            $actor,
        ): InventoryStock {
            $stock = InventoryStock::query()
                ->where('inventory_id', $inventory->id)
                ->where('variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            if (! $stock) {
                $stock = InventoryStock::query()->create([
                    'inventory_id' => $inventory->id,
                    'variant_id' => $variant->id,
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                    'available_quantity' => 0,
                ]);
                $stock = InventoryStock::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
            }

            $newQuantity = $stock->quantity + $signedQty;

            if ($newQuantity < 0) {
                throw ValidationException::withMessages([
                    'quantity' => ['Insufficient on-hand quantity.'],
                ]);
            }

            if ($newQuantity < $stock->reserved_quantity) {
                throw ValidationException::withMessages([
                    'quantity' => ['On-hand quantity cannot be less than reserved quantity.'],
                ]);
            }

            $stock->update([
                'quantity' => $newQuantity,
                'available_quantity' => $newQuantity - $stock->reserved_quantity,
            ]);

            $this->recordTransaction(
                $inventory,
                $variant,
                $type,
                $signedQty,
                $newQuantity,
                $reference,
                $actor,
            );

            $refreshed = $stock->refresh()->load(['variant.product', 'inventory']);
            $this->invalidateStorefrontIfApplicable($refreshed);

            return $refreshed;
        });
    }

    public function setOnHandQuantity(
        Inventory $inventory,
        ProductVariant $variant,
        int $targetQuantity,
        ?User $actor,
    ): InventoryStock {
        $targetQuantity = max(0, $targetQuantity);

        return DB::transaction(function () use ($inventory, $variant, $targetQuantity, $actor): InventoryStock {
            $stock = InventoryStock::query()
                ->where('inventory_id', $inventory->id)
                ->where('variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            $current = $stock?->quantity ?? 0;
            $delta = $targetQuantity - $current;

            if ($delta === 0) {
                return ($stock ?? InventoryStock::query()->firstOrCreate(
                    [
                        'inventory_id' => $inventory->id,
                        'variant_id' => $variant->id,
                    ],
                    [
                        'quantity' => 0,
                        'reserved_quantity' => 0,
                        'available_quantity' => 0,
                    ],
                ))->load(['variant.product', 'inventory']);
            }

            return $this->applyOnHandChange(
                $inventory,
                $variant,
                $delta,
                InventoryTransactionType::Adjustment,
                null,
                $actor,
            );
        });
    }

    public function setReservedQuantity(
        Inventory $inventory,
        ProductVariant $variant,
        int $targetReserved,
        ?User $actor,
    ): InventoryStock {
        $targetReserved = max(0, $targetReserved);

        return DB::transaction(function () use ($inventory, $variant, $targetReserved, $actor): InventoryStock {
            $stock = InventoryStock::query()
                ->where('inventory_id', $inventory->id)
                ->where('variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            if (! $stock) {
                $stock = InventoryStock::query()->create([
                    'inventory_id' => $inventory->id,
                    'variant_id' => $variant->id,
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                    'available_quantity' => 0,
                ]);
                $stock = InventoryStock::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
            }

            if ($targetReserved > $stock->quantity) {
                throw ValidationException::withMessages([
                    'reserved_quantity' => ['Reserved quantity cannot exceed on-hand quantity.'],
                ]);
            }

            $delta = $targetReserved - $stock->reserved_quantity;

            if ($delta === 0) {
                return $stock->load(['variant.product', 'inventory']);
            }

            $newReserved = $targetReserved;
            $newAvailable = $stock->quantity - $newReserved;

            $stock->update([
                'reserved_quantity' => $newReserved,
                'available_quantity' => $newAvailable,
            ]);

            $type = $delta > 0 ? InventoryTransactionType::Reserve : InventoryTransactionType::Release;

            $this->recordTransaction(
                $inventory,
                $variant,
                $type,
                $delta,
                $newAvailable,
                null,
                $actor,
            );

            $refreshed = $stock->refresh()->load(['variant.product', 'inventory']);
            $this->invalidateStorefrontIfApplicable($refreshed);

            return $refreshed;
        });
    }

    private function invalidateStorefrontIfApplicable(InventoryStock $stock): void
    {
        $inventory = $stock->inventory;
        if (! $inventory || ! $inventory->is_active || ! $inventory->is_storefront) {
            return;
        }

        $productSlug = $stock->variant?->product?->slug;
        $tags = ['products'];
        $paths = ['/products'];

        if ($productSlug) {
            $tags[] = 'product:'.$productSlug;
            $paths[] = '/products/'.$productSlug;
        }

        StorefrontInvalidator::invalidateCatalog($tags, $paths);
    }

    private function recordTransaction(
        Inventory $inventory,
        ProductVariant $variant,
        InventoryTransactionType $type,
        int $quantity,
        int $balanceAfter,
        ?Model $reference,
        ?User $actor,
    ): InventoryTransaction {
        $attributes = [
            'inventory_id' => $inventory->id,
            'variant_id' => $variant->id,
            'type' => $type,
            'quantity' => $quantity,
            'balance_after' => $balanceAfter,
            'user_id' => $actor?->id,
            'created_at' => now(),
        ];

        if ($reference) {
            $attributes['reference_type'] = $reference->getMorphClass();
            $attributes['reference_id'] = $reference->getKey();
        }

        return InventoryTransaction::query()->create($attributes);
    }
}
