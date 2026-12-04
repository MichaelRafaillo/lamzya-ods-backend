<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\InventoryTransfer;
use App\Models\User;

class InventoryTransferPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canManageInventory() || $actor->canViewCatalog();
    }

    public function view(User $actor, InventoryTransfer $inventoryTransfer): bool
    {
        return $actor->canManageInventory() || $actor->canViewCatalog();
    }

    public function create(User $actor): bool
    {
        return $actor->canManageInventory();
    }

    public function update(User $actor, InventoryTransfer $inventoryTransfer): bool
    {
        return $actor->canManageInventory();
    }

    public function delete(User $actor, InventoryTransfer $inventoryTransfer): bool
    {
        return $actor->canManageInventory();
    }

    public function approve(User $actor, InventoryTransfer $inventoryTransfer): bool
    {
        return $actor->canManageInventory();
    }

    public function cancel(User $actor, InventoryTransfer $inventoryTransfer): bool
    {
        return $actor->canManageInventory();
    }
}
