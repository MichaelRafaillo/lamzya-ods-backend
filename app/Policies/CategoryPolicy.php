<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canViewCatalog();
    }

    public function view(User $actor, Category $category): bool
    {
        return $actor->canViewCatalog();
    }

    public function create(User $actor): bool
    {
        return $actor->canManageCatalog();
    }

    public function update(User $actor, Category $category): bool
    {
        return $actor->canManageCatalog();
    }

    public function delete(User $actor, Category $category): bool
    {
        return $actor->canManageCatalog();
    }
}
