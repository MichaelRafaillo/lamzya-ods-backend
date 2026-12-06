<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\InventoryTransactionType;
use App\Enums\OrderStatus;
use App\Enums\OrderStockState;
use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\Order;
use App\Models\User;
use App\Services\Inventory\InventoryTransactionService;
use Illuminate\Validation\ValidationException;

class OrderInventoryService
{
    public function __construct(
        private readonly InventoryTransactionService $inventoryTransactions,
    ) {}

    /**
     * Select an active storefront warehouse capable of fulfilling the requested items.
     *
     * @param  array<int, int>  $variantQuantities  [variant_id => quantity]
     */
    public function selectStorefrontInventory(array $variantQuantities): Inventory
    {
        $inventories = Inventory::query()
            ->where('is_active', true)
            ->where('is_storefront', true)
            ->orderBy('id')
            ->get();

        if ($inventories->isEmpty()) {
            throw ValidationException::withMessages([
                'stock' => ['No active storefront warehouse is available to fulfill this order.'],
            ]);
        }

        $variantIds = array_keys($variantQuantities);

        foreach ($inventories as $candidate) {
            $availableByVariant = InventoryStock::query()
                ->where('inventory_id', $candidate->id)
                ->whereIn('variant_id', $variantIds)
                ->pluck('available_quantity', 'variant_id');

            $canFulfillAll = true;
            foreach ($variantQuantities as $variantId => $qty) {
                if ((int) ($availableByVariant[$variantId] ?? 0) < $qty) {
                    $canFulfillAll = false;
                    break;
                }
            }

            if ($canFulfillAll) {
                return $candidate;
            }
        }

        return $inventories->first();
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
}
