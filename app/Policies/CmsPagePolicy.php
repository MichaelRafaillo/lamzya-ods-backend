<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CmsPage;
use App\Models\User;

class CmsPagePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('cms.view');
    }

    public function view(User $actor, CmsPage $cmsPage): bool
    {
        return $actor->can('cms.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('cms.create');
    }

    public function update(User $actor, CmsPage $cmsPage): bool
    {
        return $actor->canAny(['cms.update', 'cms.customize']);
    }

    public function delete(User $actor, CmsPage $cmsPage): bool
    {
        return $actor->can('cms.delete');
    }
}
