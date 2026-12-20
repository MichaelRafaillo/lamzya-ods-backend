<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CmsBanner;
use App\Models\User;

class CmsBannerPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('cms.view');
    }

    public function view(User $actor, CmsBanner $cmsBanner): bool
    {
        return $actor->can('cms.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('cms.create');
    }

    public function update(User $actor, CmsBanner $cmsBanner): bool
    {
        return $actor->can('cms.update');
    }

    public function delete(User $actor, CmsBanner $cmsBanner): bool
    {
        return $actor->can('cms.delete');
    }
}
