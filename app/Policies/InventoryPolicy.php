<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Inventory;
use App\Models\User;

class InventoryPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('inventories.view');
    }

    public function view(User $actor, Inventory $inventory): bool
    {
        return $actor->can('inventories.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('inventories.create');
    }

    public function update(User $actor, Inventory $inventory): bool
    {
        return $actor->can('inventories.update');
    }

    public function delete(User $actor, Inventory $inventory): bool
    {
        return $actor->can('inventories.delete');
    }
}
