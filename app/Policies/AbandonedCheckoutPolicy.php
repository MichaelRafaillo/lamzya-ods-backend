<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class AbandonedCheckoutPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('abandoned_checkouts.view');
    }

    public function view(User $actor): bool
    {
        return $actor->can('abandoned_checkouts.view');
    }

    public function manage(User $actor): bool
    {
        return $actor->can('abandoned_checkouts.manage');
    }
}
