<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiAuditLog;
use App\Models\User;

class AiAuditLogger
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function log(?User $user, string $event, array $meta = [], ?int $conversationId = null): void
    {
        AiAuditLog::query()->create([
            'user_id' => $user?->id,
            'ai_conversation_id' => $conversationId,
            'event' => $event,
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }
}
