<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ShippingRate;
use App\Models\User;

class ShippingRatePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('shipping_rates.view') || $actor->can('orders.view');
    }

    public function view(User $actor, ShippingRate $shippingRate): bool
    {
        return $actor->can('shipping_rates.view') || $actor->can('orders.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('shipping_rates.create');
    }

    public function update(User $actor, ShippingRate $shippingRate): bool
    {
        return $actor->can('shipping_rates.update');
    }

    public function delete(User $actor, ShippingRate $shippingRate): bool
    {
        return $actor->can('shipping_rates.delete');
    }
}
