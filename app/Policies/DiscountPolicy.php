<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Discount;
use App\Models\User;

class DiscountPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canViewCatalog() || $actor->canViewOrders();
    }

    public function view(User $actor, Discount $discount): bool
    {
        return $actor->canViewCatalog() || $actor->canViewOrders();
    }

    public function create(User $actor): bool
    {
        return $actor->canManageCatalog();
    }

    public function update(User $actor, Discount $discount): bool
    {
        return $actor->canManageCatalog();
    }

    public function delete(User $actor, Discount $discount): bool
    {
        return $actor->canManageCatalog();
    }
}
