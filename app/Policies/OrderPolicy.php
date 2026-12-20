<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('orders.view');
    }

    public function view(User $actor, Order $order): bool
    {
        if (! $actor->can('orders.view')) {
            return false;
        }

        if ($actor->isDriver()) {
            return (int) $order->driver_user_id === (int) $actor->id;
        }

        return true;
    }

    public function create(User $actor): bool
    {
        return $actor->can('orders.create');
    }

    public function update(User $actor, Order $order): bool
    {
        return $actor->canAny([
            'orders.update',
            'orders.assign_driver',
            'orders.update_status',
            'orders.update_payment',
        ]);
    }

    public function delete(User $actor, Order $order): bool
    {
        return $actor->can('orders.update');
    }
}
