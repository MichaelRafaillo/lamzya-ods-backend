<?php

declare(strict_types=1);

namespace App\Services\Rbac;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

class RoleService
{
    public function __construct(
        private readonly RbacAuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{search?: string, is_active?: bool|string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = Role::query()
            ->withCount(['users', 'permissions'])
            ->orderByDesc('is_system')
            ->orderBy('name');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('label', 'like', "%{$search}%");
            });
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = (int) ($filters['per_page'] ?? 50);

        return $query->paginate(max(1, min($perPage, 100)));
    }

    /**
     * @return list<array{value: string, label: string, is_system: bool, is_active: bool}>
     */
    public function options(): array
    {
        return Role::query()
            ->where('is_active', true)
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->map(static fn (Role $role): array => [
                'value' => $role->name,
                'label' => $role->displayLabel(),
                'is_system' => $role->is_system,
                'is_active' => $role->is_active,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{module: string, label: string, permissions: list<array<string, mixed>>}>
     */
    public function permissionCatalog(): array
    {
        $grouped = Permission::query()
            ->orderBy('module')
            ->orderBy('name')
            ->get()
            ->groupBy('module');

        $moduleLabels = [
            'dashboard' => 'Dashboard',
            'ai_chat' => 'Zyra chat',
            'analytics' => 'Analytics',
            'users' => 'Users',
            'customers' => 'Customers',
            'segments' => 'Segments',
            'orders' => 'Orders',
            'abandoned_checkouts' => 'Abandoned checkouts',
            'collections' => 'Collections',
            'products' => 'Products',
            'cms' => 'CMS',
            'shipping' => 'Shipping',
            'discounts' => 'Discounts',
            'inventories' => 'Inventory locations',
            'inventory_transfers' => 'Transfers',
            'inventory_purchases' => 'Purchases',
            'ai_admin' => 'AI admin',
            'rbac' => 'Roles & access',
        ];

        return $grouped->map(function ($permissions, string $module) use ($moduleLabels): array {
            return [
                'module' => $module,
                'label' => $moduleLabels[$module] ?? Str::headline($module),
                'permissions' => $permissions->map(static fn (Permission $permission): array => [
                    'id' => $permission->id,
                    'name' => $permission->name,
                    'label' => $permission->displayLabel(),
                    'description' => $permission->description,
                    'is_sensitive' => $permission->is_sensitive,
                ])->values()->all(),
            ];
        })->values()->all();
    }

    public function find(int|string $id): Role
    {
        return Role::query()->with('permissions')->withCount('users')->findOrFail($id);
    }

    /**
     * @param  array{name?: string, label: string, description?: string|null, is_active?: bool, permissions?: list<string>}  $data
     */
    public function create(User $actor, array $data): Role
    {
        $name = $this->uniqueSlug($data['name'] ?? $data['label']);

        $role = DB::transaction(function () use ($actor, $data, $name): Role {
            /** @var Role $role */
            $role = Role::query()->create([
                'name' => $name,
                'guard_name' => 'web',
                'label' => $data['label'],
                'description' => $data['description'] ?? null,
                'is_system' => false,
                'is_active' => $data['is_active'] ?? true,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->syncPermissions($role, $data['permissions'] ?? [], $actor);

            return $role;
        });

        $this->auditLogger->log($actor, 'role.created', $role, [
            'name' => $role->name,
            'permissions' => $data['permissions'] ?? [],
        ]);

        return $role->load('permissions')->loadCount('users');
    }

    /**
     * @param  array{label?: string, description?: string|null, is_active?: bool, permissions?: list<string>}  $data
     */
    public function update(User $actor, Role $role, array $data): Role
    {
        if ($role->is_system && array_key_exists('is_active', $data) && ! $data['is_active']) {
            throw ValidationException::withMessages([
                'is_active' => ['System roles cannot be deactivated.'],
            ]);
        }

        DB::transaction(function () use ($actor, $role, $data): void {
            $role->fill([
                'label' => $data['label'] ?? $role->label,
                'description' => array_key_exists('description', $data) ? $data['description'] : $role->description,
                'is_active' => $data['is_active'] ?? $role->is_active,
                'updated_by' => $actor->id,
            ])->save();

            if (array_key_exists('permissions', $data)) {
                $this->syncPermissions($role, $data['permissions'] ?? [], $actor);
            }
        });

        $this->auditLogger->log($actor, 'role.updated', $role, [
            'name' => $role->name,
            'permissions' => $data['permissions'] ?? null,
        ]);

        return $role->fresh(['permissions'])->loadCount('users');
    }

    public function duplicate(User $actor, Role $role): Role
    {
        $copy = $this->create($actor, [
            'name' => $role->name.'_copy',
            'label' => ($role->label ?: $role->name).' (copy)',
            'description' => $role->description,
            'is_active' => true,
            'permissions' => $role->permissions->pluck('name')->all(),
        ]);

        $this->auditLogger->log($actor, 'role.duplicated', $copy, [
            'source_role_id' => $role->id,
            'source_role' => $role->name,
        ]);

        return $copy;
    }

    public function delete(User $actor, Role $role): void
    {
        if ($role->is_system) {
            throw ValidationException::withMessages([
                'role' => ['System roles cannot be deleted.'],
            ]);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => ['Cannot delete a role that is still assigned to users.'],
            ]);
        }

        $meta = ['name' => $role->name];
        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->auditLogger->log($actor, 'role.deleted', null, $meta);
    }

    /**
     * @param  list<string>  $permissionNames
     */
    private function syncPermissions(Role $role, array $permissionNames, User $actor): void
    {
        if ($role->is_system && $role->name === 'administrator') {
            // Administrator always keeps the full catalog.
            $permissionNames = Permission::query()->pluck('name')->all();
        }

        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $permissionNames)
            ->get();

        if ($permissions->count() !== count(array_unique($permissionNames))) {
            throw ValidationException::withMessages([
                'permissions' => ['One or more permissions are invalid.'],
            ]);
        }

        if (! $actor->hasRole('administrator')
            && $permissions->contains(fn (Permission $p): bool => str_starts_with($p->name, 'roles.'))) {
            throw ValidationException::withMessages([
                'permissions' => ['Only administrators can grant RBAC permissions.'],
            ]);
        }

        $role->syncPermissions($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function uniqueSlug(string $value): string
    {
        $base = Str::slug($value, '_');
        $base = $base !== '' ? $base : 'role';
        $candidate = $base;
        $i = 2;

        while (Role::query()->where('name', $candidate)->where('guard_name', 'web')->exists()) {
            $candidate = $base.'_'.$i;
            $i++;
        }

        return $candidate;
    }
}
