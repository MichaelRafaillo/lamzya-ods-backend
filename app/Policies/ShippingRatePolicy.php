<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ShippingRate;
use App\Models\User;

class ShippingRatePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canViewCatalog() || $actor->canViewOrders();
    }

    public function view(User $actor, ShippingRate $shippingRate): bool
    {
        return $actor->canViewCatalog() || $actor->canViewOrders();
    }

    public function create(User $actor): bool
    {
        return $actor->canManageCatalog();
    }

    public function update(User $actor, ShippingRate $shippingRate): bool
    {
        return $actor->canManageCatalog();
    }

    public function delete(User $actor, ShippingRate $shippingRate): bool
    {
        return $actor->canManageCatalog();
    }
}
