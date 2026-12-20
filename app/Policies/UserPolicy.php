<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('users.view');
    }

    public function view(User $actor, User $user): bool
    {
        return $actor->can('users.view') || $actor->is($user);
    }

    public function create(User $actor): bool
    {
        return $actor->can('users.create');
    }

    public function update(User $actor, User $user): bool
    {
        if (! $actor->can('users.update')) {
            return false;
        }

        if ($actor->isAdministrator()) {
            return true;
        }

        return ! $user->isAdministrator();
    }

    public function delete(User $actor, User $user): bool
    {
        return $actor->can('users.delete') && ! $actor->is($user);
    }
}
