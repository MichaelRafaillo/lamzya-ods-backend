<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Collection;
use App\Models\User;

class CollectionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('collections.view');
    }

    public function view(User $actor, Collection $collection): bool
    {
        return $actor->can('collections.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('collections.create');
    }

    public function update(User $actor, Collection $collection): bool
    {
        return $actor->can('collections.update');
    }

    public function delete(User $actor, Collection $collection): bool
    {
        return $actor->can('collections.delete');
    }
}
