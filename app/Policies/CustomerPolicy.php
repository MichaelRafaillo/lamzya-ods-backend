<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canViewCustomers();
    }

    public function view(User $actor, Customer $customer): bool
    {
        return $actor->canViewCustomers();
    }

    public function create(User $actor): bool
    {
        return $actor->canManageCustomers();
    }

    public function update(User $actor, Customer $customer): bool
    {
        return $actor->canManageCustomers();
    }

    public function delete(User $actor, Customer $customer): bool
    {
        return $actor->canManageCustomers();
    }
}
