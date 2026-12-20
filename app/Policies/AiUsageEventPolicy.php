<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class AiUsageEventPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('ai.usage.view');
    }

    public function view(User $actor): bool
    {
        return $actor->can('ai.usage.view');
    }
}
