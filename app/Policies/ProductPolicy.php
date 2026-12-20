<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('products.view');
    }

    public function view(User $actor, Product $product): bool
    {
        return $actor->can('products.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('products.create');
    }

    public function update(User $actor, Product $product): bool
    {
        return $actor->can('products.update');
    }

    public function delete(User $actor, Product $product): bool
    {
        return $actor->can('products.delete');
    }
}
