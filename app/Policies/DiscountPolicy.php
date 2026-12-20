<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Discount;
use App\Models\User;

class DiscountPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('discounts.view') || $actor->can('orders.view');
    }

    public function view(User $actor, Discount $discount): bool
    {
        return $actor->can('discounts.view') || $actor->can('orders.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('discounts.create');
    }

    public function update(User $actor, Discount $discount): bool
    {
        return $actor->can('discounts.update');
    }

    public function delete(User $actor, Discount $discount): bool
    {
        return $actor->can('discounts.delete');
    }
}
