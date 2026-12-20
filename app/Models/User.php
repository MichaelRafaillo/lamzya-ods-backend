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
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Spatie permission guard (Sanctum API tokens still authenticate this model).
     */
    protected string $guard_name = 'web';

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

    protected static function booted(): void
    {
        static::created(function (User $user): void {
            $legacy = $user->getAttributes()['role'] ?? $user->getRawOriginal('role');
            if ($legacy instanceof \BackedEnum) {
                $legacy = $legacy->value;
            }

            if (! is_string($legacy) || $legacy === '') {
                return;
            }

            if ($user->hasRole($legacy)) {
                return;
            }

            try {
                // Defer until the create transaction finishes (tests/seeders wrap creates).
                $assign = static function () use ($user, $legacy): void {
                    if (! $user->hasRole($legacy)) {
                        $user->assignRole($legacy);
                    }
                };

                if (\Illuminate\Support\Facades\DB::transactionLevel() > 0) {
                    \Illuminate\Support\Facades\DB::afterCommit($assign);
                } else {
                    $assign();
                }
            } catch (\Throwable $exception) {
                // Permission tables / roles may not exist yet during early migrations.
                logger()->warning('User role backfill failed', [
                    'user_id' => $user->id,
                    'role' => $legacy,
                    'error' => $exception->getMessage(),
                ]);
            }
        });
    }

    protected function avatarUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => MediaStorage::url($this->avatar));
    }

    public function isAdministrator(): bool
    {
        return $this->hasRole('administrator');
    }

    public function isModerator(): bool
    {
        return $this->hasRole('moderator');
    }

    public function canManageUsers(): bool
    {
        return $this->canAny(['users.view', 'users.update', 'users.create', 'users.delete']);
    }

    public function canManageCatalog(): bool
    {
        return $this->canAny([
            'products.create',
            'products.update',
            'products.delete',
            'collections.create',
            'collections.update',
            'collections.delete',
            'cms.create',
            'cms.update',
            'cms.delete',
            'cms.customize',
            'discounts.create',
            'discounts.update',
            'discounts.delete',
            'shipping_rates.create',
            'shipping_rates.update',
            'shipping_rates.delete',
        ]);
    }

    public function canManageInventory(): bool
    {
        return $this->canAny([
            'inventories.create',
            'inventories.update',
            'inventories.delete',
            'inventory_transfers.create',
            'inventory_transfers.update',
            'inventory_transfers.approve',
            'inventory_purchases.create',
            'inventory_purchases.update',
            'inventory_purchases.receive',
        ]);
    }

    public function canViewCatalog(): bool
    {
        return $this->canAny([
            'products.view',
            'collections.view',
            'cms.view',
            'discounts.view',
            'shipping_rates.view',
        ]) || $this->canManageCatalog();
    }

    public function canManageCustomers(): bool
    {
        return $this->canAny([
            'customers.create',
            'customers.update',
            'customers.delete',
        ]);
    }

    public function canViewCustomers(): bool
    {
        return $this->can('customers.view') || $this->canManageCustomers();
    }

    public function canManageOrders(): bool
    {
        return $this->canAny([
            'orders.create',
            'orders.update',
            'orders.assign_driver',
            'orders.update_status',
            'orders.update_payment',
        ]);
    }

    public function canViewOrders(): bool
    {
        return $this->can('orders.view') || $this->canManageOrders();
    }

    /**
     * Exclusive driver shell: has driver role and no staff dashboard access.
     */
    public function isDriver(): bool
    {
        return $this->hasRole('driver') && ! $this->canAccessStaffApp();
    }

    public function canAccessStaffApp(): bool
    {
        return $this->can('dashboard.view');
    }
}
