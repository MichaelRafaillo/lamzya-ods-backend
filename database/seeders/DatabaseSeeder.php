<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'System Administrator',
                'email' => 'admin@lamzya-ods.test',
                'password' => Hash::make('password'),
                'role' => UserRole::Administrator,
                'avatar' => 'https://i.pravatar.cc/150?u=admin',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        User::factory()
            ->count(24)
            ->create();

        $this->call(CatalogSeeder::class);
        $this->call(DriverSeeder::class);
        $this->call(CustomerSeeder::class);
        $this->call(OrderSeeder::class);
        $this->call(CustomerSegmentSeeder::class);
    }
}
