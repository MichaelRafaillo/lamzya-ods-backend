<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('roles.view');
    }

    public function view(User $actor, Role $role): bool
    {
        return $actor->can('roles.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('roles.create');
    }

    public function update(User $actor, Role $role): bool
    {
        return $actor->can('roles.update');
    }

    public function delete(User $actor, Role $role): bool
    {
        return $actor->can('roles.delete') && ! $role->is_system;
    }

    public function assign(User $actor): bool
    {
        return $actor->can('roles.assign');
    }
}
