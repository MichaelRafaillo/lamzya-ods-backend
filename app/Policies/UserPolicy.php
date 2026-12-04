<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canManageUsers();
    }

    public function view(User $actor, User $user): bool
    {
        return $actor->canManageUsers() || $actor->is($user);
    }

    public function create(User $actor): bool
    {
        return $actor->isAdministrator();
    }

    public function update(User $actor, User $user): bool
    {
        if ($actor->isAdministrator()) {
            return true;
        }

        return $actor->isModerator() && ! $user->isAdministrator();
    }

    public function delete(User $actor, User $user): bool
    {
        return $actor->isAdministrator() && ! $actor->is($user);
    }
}
