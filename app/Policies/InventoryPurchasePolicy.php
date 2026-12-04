<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\InventoryPurchase;
use App\Models\User;

class InventoryPurchasePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canManageInventory() || $actor->canViewCatalog();
    }

    public function view(User $actor, InventoryPurchase $inventoryPurchase): bool
    {
        return $actor->canManageInventory() || $actor->canViewCatalog();
    }

    public function create(User $actor): bool
    {
        return $actor->canManageInventory();
    }

    public function update(User $actor, InventoryPurchase $inventoryPurchase): bool
    {
        return $actor->canManageInventory();
    }

    public function receive(User $actor, InventoryPurchase $inventoryPurchase): bool
    {
        return $actor->canManageInventory();
    }

    public function cancel(User $actor, InventoryPurchase $inventoryPurchase): bool
    {
        return $actor->canManageInventory();
    }
}
