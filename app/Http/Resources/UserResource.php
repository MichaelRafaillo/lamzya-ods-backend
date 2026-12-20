<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $roles = $this->relationLoaded('roles')
            ? $this->roles
            : $this->roles()->get();

        $roleNames = $roles->pluck('name')->values()->all();
        $primaryRole = $this->role?->value
            ?? ($roleNames[0] ?? null);

        $permissions = $this->getAllPermissions()
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'role' => $primaryRole,
            'role_label' => $this->role?->label()
                ?? ($roles->first()?->displayLabel()),
            'roles' => $roles->map(static fn ($role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => method_exists($role, 'displayLabel') ? $role->displayLabel() : $role->name,
            ])->values()->all(),
            'permissions' => $permissions,
            'avatar' => $this->avatar,
            'avatar_url' => $this->avatar_url,
            'is_active' => $this->is_active,
            'email_verified_at' => $this->email_verified_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
