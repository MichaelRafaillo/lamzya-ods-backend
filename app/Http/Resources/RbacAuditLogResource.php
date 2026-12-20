<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RbacAuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'meta' => $this->meta,
            'created_at' => $this->created_at?->toIso8601String(),
            'actor' => $this->actor ? [
                'id' => $this->actor->id,
                'name' => $this->actor->name,
                'username' => $this->actor->username,
            ] : null,
            'subject' => $this->subjectPayload(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function subjectPayload(): ?array
    {
        $subject = $this->subject;
        $meta = is_array($this->meta) ? $this->meta : [];

        if ($subject instanceof User) {
            return [
                'type' => 'user',
                'id' => $subject->id,
                'label' => $subject->name ?: $subject->username,
                'username' => $subject->username,
            ];
        }

        if ($subject instanceof Role) {
            return [
                'type' => 'role',
                'id' => $subject->id,
                'label' => $subject->label ?: $subject->name,
                'name' => $subject->name,
            ];
        }

        if ($this->subject_id) {
            $type = str_contains((string) $this->subject_type, 'Role') ? 'role' : 'user';

            $fallback = $type === 'role'
                ? 'Deleted role #' . $this->subject_id
                : 'Deleted staff user #' . $this->subject_id;

            return [
                'type' => $type,
                'id' => $this->subject_id,
                'label' => $meta['name'] ?? $meta['username'] ?? $fallback,
                'username' => $meta['username'] ?? null,
                'name' => $meta['name'] ?? null,
            ];
        }

        if (filled($meta['name'] ?? null) || filled($meta['username'] ?? null)) {
            return [
                'type' => filled($meta['username'] ?? null) ? 'user' : 'role',
                'id' => null,
                'label' => $meta['name'] ?? $meta['username'],
                'username' => $meta['username'] ?? null,
                'name' => $meta['name'] ?? null,
            ];
        }

        return null;
    }
}
