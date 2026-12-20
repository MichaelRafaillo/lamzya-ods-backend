<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (config('permissions.permissions', []) as $definition) {
            Permission::query()->updateOrCreate(
                [
                    'name' => $definition['name'],
                    'guard_name' => 'web',
                ],
                [
                    'module' => $definition['module'],
                    'label' => $definition['label'],
                    'description' => $definition['description'] ?? null,
                    'is_sensitive' => (bool) ($definition['is_sensitive'] ?? false),
                ],
            );
        }
    }
}
