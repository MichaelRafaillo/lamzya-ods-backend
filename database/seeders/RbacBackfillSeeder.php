<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class RbacBackfillSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->orderBy('id')->each(function (User $user): void {
            $legacy = $user->getRawOriginal('role') ?? $user->role;

            if ($legacy instanceof \BackedEnum) {
                $legacy = $legacy->value;
            }

            $legacy = is_string($legacy) ? $legacy : null;

            if ($legacy === null || $legacy === '') {
                return;
            }

            if (! $user->hasRole($legacy)) {
                $user->syncRoles([$legacy]);
            }
        });
    }
}
