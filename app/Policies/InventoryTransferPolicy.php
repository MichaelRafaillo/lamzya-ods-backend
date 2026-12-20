<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\InventoryTransfer;
use App\Models\User;

class InventoryTransferPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('inventory_transfers.view');
    }

    public function view(User $actor, InventoryTransfer $inventoryTransfer): bool
    {
        return $actor->can('inventory_transfers.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('inventory_transfers.create');
    }

    public function update(User $actor, InventoryTransfer $inventoryTransfer): bool
    {
        return $actor->can('inventory_transfers.update');
    }

    public function delete(User $actor, InventoryTransfer $inventoryTransfer): bool
    {
        return $actor->can('inventory_transfers.cancel');
    }

    public function approve(User $actor, InventoryTransfer $inventoryTransfer): bool
    {
        return $actor->can('inventory_transfers.approve');
    }

    public function cancel(User $actor, InventoryTransfer $inventoryTransfer): bool
    {
        return $actor->can('inventory_transfers.cancel');
    }
}
