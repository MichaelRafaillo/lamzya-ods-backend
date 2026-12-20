<?php

declare(strict_types=1);

namespace App\Services\Rbac;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffAccessService
{
    public function __construct(
        private readonly RbacAuditLogger $auditLogger,
    ) {}

    /**
     * @param  list<string>  $roleNames
     */
    public function syncRoles(User $actor, User $user, array $roleNames): User
    {
        $roleNames = array_values(array_unique(array_filter($roleNames)));

        if ($roleNames === []) {
            throw ValidationException::withMessages([
                'roles' => ['At least one role is required.'],
            ]);
        }

        $roles = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $roleNames)
            ->where('is_active', true)
            ->get();

        if ($roles->count() !== count($roleNames)) {
            throw ValidationException::withMessages([
                'roles' => ['One or more roles are invalid or inactive.'],
            ]);
        }

        if ($roles->contains(fn (Role $role): bool => $role->name === 'administrator')
            && ! $actor->hasRole('administrator')) {
            throw ValidationException::withMessages([
                'roles' => ['Only administrators can assign the administrator role.'],
            ]);
        }

        $this->guardLastAdministrator($user, $roleNames);

        $previous = $user->getRoleNames()->values()->all();

        DB::transaction(function () use ($user, $roles): void {
            $user->syncRoles($roles);
            $user->forceFill([
                'role' => $this->legacyRoleMirror($user),
            ])->save();
        });

        $assigned = $user->fresh() ?? $user;

        $this->auditLogger->log($actor, 'roles.assigned', $assigned, [
            'name' => $assigned->name,
            'username' => $assigned->username,
            'previous' => $previous,
            'roles' => $assigned->getRoleNames()->values()->all(),
        ]);

        return $assigned->fresh(['roles']);
    }

    /**
     * @param  list<string>  $incomingRoleNames
     */
    public function guardLastAdministrator(User $user, array $incomingRoleNames): void
    {
        if (! $user->hasRole('administrator')) {
            return;
        }

        if (in_array('administrator', $incomingRoleNames, true)) {
            return;
        }

        $otherAdmins = User::role('administrator')
            ->where('users.id', '!=', $user->id)
            ->where('is_active', true)
            ->count();

        if ($otherAdmins === 0) {
            throw ValidationException::withMessages([
                'roles' => ['Cannot remove the last active administrator.'],
            ]);
        }
    }

    public function guardLastAdministratorDeactivation(User $user, bool $willBeActive): void
    {
        if ($willBeActive || ! $user->hasRole('administrator') || ! $user->is_active) {
            return;
        }

        $otherAdmins = User::role('administrator')
            ->where('users.id', '!=', $user->id)
            ->where('is_active', true)
            ->count();

        if ($otherAdmins === 0) {
            throw ValidationException::withMessages([
                'is_active' => ['Cannot deactivate the last active administrator.'],
            ]);
        }
    }

    public function guardLastAdministratorDeletion(User $user): void
    {
        if (! $user->hasRole('administrator')) {
            return;
        }

        $otherAdmins = User::role('administrator')
            ->where('users.id', '!=', $user->id)
            ->where('is_active', true)
            ->count();

        if ($otherAdmins === 0) {
            throw ValidationException::withMessages([
                'user' => ['Cannot delete the last active administrator.'],
            ]);
        }
    }

    /**
     * Keep legacy users.role in sync for one release (primary role preference).
     */
    public function legacyRoleMirror(User $user): string
    {
        $names = $user->getRoleNames();

        foreach (['administrator', 'moderator', 'editor', 'inventory_user', 'driver'] as $preferred) {
            if ($names->contains($preferred)) {
                return $preferred;
            }
        }

        return $names->first() ?: 'editor';
    }

    /**
     * @return list<string>
     */
    public function effectivePermissions(User $user): array
    {
        return $user->getAllPermissions()
            ->pluck('name')
            ->sort()
            ->values()
            ->all();
    }
}
