<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canViewOrders();
    }

    public function view(User $actor, Order $order): bool
    {
        if (! $actor->canViewOrders()) {
            return false;
        }

        if ($actor->role === UserRole::Driver) {
            return (int) $order->driver_user_id === (int) $actor->id;
        }

        return true;
    }

    public function create(User $actor): bool
    {
        return $actor->canManageOrders();
    }

    public function update(User $actor, Order $order): bool
    {
        return $actor->canManageOrders();
    }

    public function delete(User $actor, Order $order): bool
    {
        return $actor->canManageOrders();
    }
}
