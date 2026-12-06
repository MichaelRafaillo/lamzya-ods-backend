<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CmsPage;
use App\Models\User;

class CmsPagePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canViewCatalog();
    }

    public function view(User $actor, CmsPage $page): bool
    {
        return $actor->canViewCatalog();
    }

    public function create(User $actor): bool
    {
        return $actor->canManageCatalog();
    }

    public function update(User $actor, CmsPage $page): bool
    {
        return $actor->canManageCatalog();
    }

    public function delete(User $actor, CmsPage $page): bool
    {
        return $actor->canManageCatalog();
    }
}
