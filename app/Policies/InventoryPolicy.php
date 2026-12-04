<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Inventory;
use App\Models\User;

class InventoryPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canManageInventory() || $actor->canViewCatalog();
    }

    public function view(User $actor, Inventory $inventory): bool
    {
        return $actor->canManageInventory() || $actor->canViewCatalog();
    }

    public function create(User $actor): bool
    {
        return $actor->canManageInventory();
    }

    public function update(User $actor, Inventory $inventory): bool
    {
        return $actor->canManageInventory();
    }

    public function delete(User $actor, Inventory $inventory): bool
    {
        return $actor->canManageInventory();
    }
}
