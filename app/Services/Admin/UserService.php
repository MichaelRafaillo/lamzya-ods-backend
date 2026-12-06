<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\MediaStorage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class UserService
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public function roles(): array
    {
        return array_values(array_map(
            static fn (UserRole $role): array => [
                'value' => $role->value,
                'label' => $role->label(),
            ],
            UserRole::cases(),
        ));
    }

    /**
     * @param  array{search?: string, role?: string, is_active?: bool|string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = User::query()->latest();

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
            $query->where('role', $filters['role']);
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
    public function create(array $data, ?UploadedFile $avatar = null): User
    {
        return DB::transaction(function () use ($data, $avatar): User {
            if ($avatar instanceof UploadedFile) {
                $data['avatar'] = $this->storeAvatar($avatar);
            }

            return User::query()->create($data);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data, ?UploadedFile $avatar = null): User
    {
        return DB::transaction(function () use ($user, $data, $avatar): User {
            if (array_key_exists('password', $data) && blank($data['password'])) {
                unset($data['password']);
            }

            if ($avatar instanceof UploadedFile) {
                $this->deleteStoredAvatar($user->avatar);
                $data['avatar'] = $this->storeAvatar($avatar);
            }

            $user->update($data);

            return $user->refresh();
        });
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->deleteStoredAvatar($user->avatar);
            $user->tokens()->delete();
            $user->delete();
        });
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
