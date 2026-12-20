<?php

declare(strict_types=1);

namespace App\Services\Rbac;

use App\Models\RbacAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RbacAuditLogger
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function log(?User $actor, string $action, ?Model $subject = null, array $meta = []): RbacAuditLog
    {
        return RbacAuditLog::query()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'meta' => $meta === [] ? null : $meta,
        ]);
    }
}
