<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use App\Support\MediaStorage;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'avatar',
        'is_active',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @var list<string>
     */
    protected $appends = [
        'avatar_url',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    protected function avatarUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => MediaStorage::url($this->avatar));
    }

    public function isAdministrator(): bool
    {
        return $this->role === UserRole::Administrator;
    }

    public function isModerator(): bool
    {
        return $this->role === UserRole::Moderator;
    }

    public function canManageUsers(): bool
    {
        return in_array($this->role, [UserRole::Administrator, UserRole::Moderator], true);
    }

    public function canManageCatalog(): bool
    {
        return in_array($this->role, [
            UserRole::Administrator,
            UserRole::Moderator,
            UserRole::Editor,
        ], true);
    }

    public function canManageInventory(): bool
    {
        return in_array($this->role, [
            UserRole::Administrator,
            UserRole::Moderator,
            UserRole::InventoryUser,
        ], true);
    }

    public function canViewCatalog(): bool
    {
        return $this->canManageCatalog() || $this->role === UserRole::InventoryUser;
    }

    public function canManageCustomers(): bool
    {
        return $this->canManageCatalog();
    }

    public function canViewCustomers(): bool
    {
        return $this->canViewCatalog();
    }

    public function canManageOrders(): bool
    {
        return $this->canManageCatalog();
    }

    public function canViewOrders(): bool
    {
        return $this->canViewCatalog() || $this->role === UserRole::Driver;
    }

    public function isDriver(): bool
    {
        return $this->role === UserRole::Driver;
    }

    public function canAccessStaffApp(): bool
    {
        return ! $this->isDriver();
    }
}
