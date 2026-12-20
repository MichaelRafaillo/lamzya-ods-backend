<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\User;
use App\Services\Rbac\RoleService;
use App\Services\Rbac\RbacAuditLogger;
use App\Services\Rbac\StaffAccessService;
use App\Support\MediaStorage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class UserService
{
    public function __construct(
        private readonly StaffAccessService $staffAccessService,
        private readonly RoleService $roleService,
        private readonly RbacAuditLogger $auditLogger,
    ) {}

    /**
     * @return list<array{value: string, label: string, is_system: bool, is_active: bool}>
     */
    public function roles(): array
    {
        return $this->roleService->options();
    }

    /**
     * @param  array{search?: string, role?: string, is_active?: bool|string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = User::query()->with('roles')->latest();

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['role'])) {
            $query->role($filters['role']);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = (int) ($filters['per_page'] ?? 15);

        return $query->paginate(max(1, min($perPage, 100)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data, ?UploadedFile $avatar = null): User
    {
        return DB::transaction(function () use ($actor, $data, $avatar): User {
            if ($avatar instanceof UploadedFile) {
                $data['avatar'] = $this->storeAvatar($avatar);
            }

            $roleNames = $this->extractRoleNames($data);
            unset($data['roles'], $data['role']);

            $data['role'] = $roleNames[0];

            $user = User::query()->create($data);
            $this->staffAccessService->syncRoles($actor, $user, $roleNames);

            $this->auditLogger->log($actor, 'user.created', $user, [
                'name' => $user->name,
                'username' => $user->username,
                'roles' => $roleNames,
            ]);

            return $user->fresh(['roles']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, User $user, array $data, ?UploadedFile $avatar = null): User
    {
        return DB::transaction(function () use ($actor, $user, $data, $avatar): User {
            if (array_key_exists('password', $data) && blank($data['password'])) {
                unset($data['password']);
            }

            if ($avatar instanceof UploadedFile) {
                $this->deleteStoredAvatar($user->avatar);
                $data['avatar'] = $this->storeAvatar($avatar);
            }

            if (array_key_exists('is_active', $data)) {
                $this->staffAccessService->guardLastAdministratorDeactivation(
                    $user,
                    filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN),
                );
            }

            $roleNames = null;
            if (array_key_exists('roles', $data) || array_key_exists('role', $data)) {
                $roleNames = $this->extractRoleNames($data);
                unset($data['roles'], $data['role']);
                $data['role'] = $roleNames[0];
            }

            $user->update($data);

            if ($roleNames !== null) {
                $this->staffAccessService->syncRoles($actor, $user, $roleNames);
            }

            if (array_key_exists('is_active', $data)) {
                $this->auditLogger->log($actor, 'user.active_changed', $user, [
                    'name' => $user->name,
                    'username' => $user->username,
                    'is_active' => (bool) $user->is_active,
                ]);
            }

            return $user->fresh(['roles']);
        });
    }

    public function delete(User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user): void {
            $this->staffAccessService->guardLastAdministratorDeletion($user);
            $this->deleteStoredAvatar($user->avatar);
            $user->tokens()->delete();

            $this->auditLogger->log($actor, 'user.deleted', $user, [
                'name' => $user->name,
                'username' => $user->username,
            ]);

            $user->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function extractRoleNames(array $data): array
    {
        if (! empty($data['roles']) && is_array($data['roles'])) {
            return array_values(array_unique(array_map('strval', $data['roles'])));
        }

        if (! empty($data['role'])) {
            return [(string) $data['role']];
        }

        return ['editor'];
    }

    private function storeAvatar(UploadedFile $avatar): string
    {
        return MediaStorage::store($avatar, 'avatars');
    }

    private function deleteStoredAvatar(?string $path): void
    {
        MediaStorage::delete($path);
    }
}
