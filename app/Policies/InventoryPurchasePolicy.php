<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\InventoryPurchase;
use App\Models\User;

class InventoryPurchasePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('inventory_purchases.view');
    }

    public function view(User $actor, InventoryPurchase $inventoryPurchase): bool
    {
        return $actor->can('inventory_purchases.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('inventory_purchases.create');
    }

    public function update(User $actor, InventoryPurchase $inventoryPurchase): bool
    {
        return $actor->can('inventory_purchases.update');
    }

    public function delete(User $actor, InventoryPurchase $inventoryPurchase): bool
    {
        return $actor->can('inventory_purchases.cancel');
    }

    public function receive(User $actor, InventoryPurchase $inventoryPurchase): bool
    {
        return $actor->can('inventory_purchases.receive');
    }

    public function cancel(User $actor, InventoryPurchase $inventoryPurchase): bool
    {
        return $actor->can('inventory_purchases.cancel');
    }
}
