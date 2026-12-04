<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canViewCatalog();
    }

    public function view(User $actor, Product $product): bool
    {
        return $actor->canViewCatalog();
    }

    public function create(User $actor): bool
    {
        return $actor->canManageCatalog();
    }

    public function update(User $actor, Product $product): bool
    {
        return $actor->canManageCatalog();
    }

    public function delete(User $actor, Product $product): bool
    {
        return $actor->canManageCatalog();
    }
}
