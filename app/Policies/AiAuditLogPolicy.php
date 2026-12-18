<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AiAuditLog;
use App\Models\User;

class AiAuditLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isAdministrator();
    }

    public function view(User $actor, AiAuditLog $aiAuditLog): bool
    {
        return $actor->isAdministrator();
    }
}
