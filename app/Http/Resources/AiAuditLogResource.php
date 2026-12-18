<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AiAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiAuditLog
 */
class AiAuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'meta' => $this->meta ?? [],
            'ai_conversation_id' => $this->ai_conversation_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'user' => $this->whenLoaded('user', function () {
                if ($this->user === null) {
                    return null;
                }

                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'username' => $this->user->username,
                    'email' => $this->user->email,
                    'role' => $this->user->role?->value ?? $this->user->role,
                ];
            }),
        ];
    }
}
