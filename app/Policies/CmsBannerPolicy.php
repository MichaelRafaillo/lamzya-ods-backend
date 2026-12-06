<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CmsBanner;
use App\Models\User;

class CmsBannerPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canViewCatalog();
    }

    public function view(User $actor, CmsBanner $banner): bool
    {
        return $actor->canViewCatalog();
    }

    public function create(User $actor): bool
    {
        return $actor->canManageCatalog();
    }

    public function update(User $actor, CmsBanner $banner): bool
    {
        return $actor->canManageCatalog();
    }

    public function delete(User $actor, CmsBanner $banner): bool
    {
        return $actor->canManageCatalog();
    }
}
