<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\InventoryTransactionType;
use App\Enums\OrderStatus;
use App\Enums\OrderStockState;
use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Inventory\InventoryTransactionService;
use Illuminate\Validation\ValidationException;

class OrderInventoryService
{
    public function __construct(
        private readonly InventoryTransactionService $inventoryTransactions,
    ) {}

    /**
     * Select the storefront warehouse that can fulfill every requested item.
     * An order is always fulfilled from one warehouse, so no single warehouse
     * covering all items is a hard failure.
     *
     * @param  array<int, int>  $variantQuantities  [variant_id => quantity]
     */
    public function selectStorefrontInventory(array $variantQuantities): Inventory
    {
        [$inventory, $issue] = $this->resolveFulfillingInventory($variantQuantities);

        if ($inventory === null) {
            throw ValidationException::withMessages([
                'stock' => [$issue],
            ]);
        }

        return $inventory;
    }

    /**
     * Non-throwing counterpart of selectStorefrontInventory for checkout previews.
     *
     * @param  array<int, int>  $variantQuantities  [variant_id => quantity]
     * @return string|null null when a single storefront warehouse can fulfill the order
     */
    public function fulfillmentIssue(array $variantQuantities): ?string
    {
        return $this->resolveFulfillingInventory($variantQuantities)[1];
    }

    public function reserveForOrder(Order $order, ?User $actor = null): void
    {
        $order->loadMissing(['inventory', 'items.variant']);

        if (! $order->inventory) {
            throw ValidationException::withMessages([
                'inventory_id' => ['An inventory warehouse is required to reserve order stock.'],
            ]);
        }

        foreach ($order->items as $item) {
            if (! $item->variant) {
                continue;
            }

            $this->inventoryTransactions->reserveQuantity(
                $order->inventory,
                $item->variant,
                $item->quantity,
                $order,
                $actor,
            );
        }

        $order->update(['stock_state' => OrderStockState::Reserved->value]);
    }

    public function handleStatusTransition(Order $order, OrderStatus $to, ?User $actor = null): void
    {
        if ($order->inventory_id === null || $order->stock_state === OrderStockState::None) {
            return;
        }

        $order->loadMissing(['inventory', 'items.variant']);
        if (! $order->inventory) {
            return;
        }

        if ($to === OrderStatus::Fulfilled && $order->stock_state === OrderStockState::Reserved) {
            foreach ($order->items as $item) {
                if (! $item->variant) {
                    continue;
                }

                $this->inventoryTransactions->commitReservedSale(
                    $order->inventory,
                    $item->variant,
                    $item->quantity,
                    $order,
                    $actor,
                );
            }

            $order->update(['stock_state' => OrderStockState::Committed->value]);

            return;
        }

        if ($to === OrderStatus::CancelledOnConfirmation && $order->stock_state === OrderStockState::Reserved) {
            foreach ($order->items as $item) {
                if (! $item->variant) {
                    continue;
                }

                $this->inventoryTransactions->releaseReservedQuantity(
                    $order->inventory,
                    $item->variant,
                    $item->quantity,
                    $order,
                    $actor,
                );
            }

            $order->update(['stock_state' => OrderStockState::Released->value]);

            return;
        }

        if ($to === OrderStatus::CancelledInDelivery && $order->stock_state === OrderStockState::Committed) {
            foreach ($order->items as $item) {
                if (! $item->variant) {
                    continue;
                }

                $this->inventoryTransactions->applyOnHandChange(
                    $order->inventory,
                    $item->variant,
                    $item->quantity,
                    InventoryTransactionType::Return,
                    $order,
                    $actor,
                );
            }

            $order->update(['stock_state' => OrderStockState::Returned->value]);
        }
    }

    public function releaseBeforeDelete(Order $order, ?User $actor = null): void
    {
        if ($order->inventory_id === null || $order->stock_state !== OrderStockState::Reserved) {
            return;
        }

        $order->loadMissing(['inventory', 'items.variant']);
        if (! $order->inventory) {
            return;
        }

        foreach ($order->items as $item) {
            if (! $item->variant) {
                continue;
            }

            $this->inventoryTransactions->releaseReservedQuantity(
                $order->inventory,
                $item->variant,
                $item->quantity,
                $order,
                $actor,
            );
        }

        $order->update(['stock_state' => OrderStockState::Released->value]);
    }

    /**
     * Returns the first active storefront warehouse that covers all items, or
     * null plus a shopper-facing message listing the shortages in the closest warehouse.
     *
     * @param  array<int, int>  $variantQuantities  [variant_id => quantity]
     * @return array{0: Inventory|null, 1: string|null}
     */
    private function resolveFulfillingInventory(array $variantQuantities): array
    {
        $inventories = Inventory::query()
            ->where('is_active', true)
            ->where('is_storefront', true)
            ->orderBy('id')
            ->get();

        if ($inventories->isEmpty()) {
            return [null, 'No active storefront warehouse is available to fulfill this order.'];
        }

        $variantIds = array_keys($variantQuantities);
        $variants = ProductVariant::query()->whereIn('id', $variantIds)->get()->keyBy('id');

        /** @var list<string>|null $closestShortages */
        $closestShortages = null;

        foreach ($inventories as $candidate) {
            $available = InventoryStock::query()
                ->where('inventory_id', $candidate->id)
                ->whereIn('variant_id', $variantIds)
                ->pluck('available_quantity', 'variant_id');

            $shortages = [];
            foreach ($variantQuantities as $variantId => $qty) {
                $have = (int) ($available[$variantId] ?? 0);

                if ($have < $qty) {
                    $label = $variants->get($variantId)?->sku ?? '#'.$variantId;
                    $shortages[] = "{$label} (need {$qty}, have {$have})";
                }
            }

            if ($shortages === []) {
                return [$candidate, null];
            }

            if ($closestShortages === null || count($shortages) < count($closestShortages)) {
                $closestShortages = $shortages;
            }
        }

        return [
            null,
            'No single storefront warehouse has enough stock for every item in this order. Short: '
                .implode(', ', $closestShortages ?? [])
                .'. Reduce quantities or order these items separately.',
        ];
    }
}
