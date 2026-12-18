<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AiUsageEvent;
use App\Models\User;

class AiUsageEventPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isAdministrator();
    }

    public function view(User $actor, AiUsageEvent $aiUsageEvent): bool
    {
        return $actor->isAdministrator();
    }
}
