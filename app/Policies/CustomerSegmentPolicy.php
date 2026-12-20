<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CustomerSegment;
use App\Models\User;

class CustomerSegmentPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('segments.view');
    }

    public function view(User $actor, CustomerSegment $customerSegment): bool
    {
        return $actor->can('segments.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('segments.create');
    }

    public function update(User $actor, CustomerSegment $customerSegment): bool
    {
        return $actor->can('segments.update');
    }

    public function delete(User $actor, CustomerSegment $customerSegment): bool
    {
        return $actor->can('segments.delete');
    }
}
