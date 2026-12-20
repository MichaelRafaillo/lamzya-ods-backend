<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DriverSeeder extends Seeder
{
    /**
     * @var list<array{username: string, name: string, email: string}>
     */
    private const DRIVERS = [
        ['username' => 'driver01', 'name' => 'Ahmed Hassan', 'email' => 'driver01@lamzya-ods.test'],
        ['username' => 'driver02', 'name' => 'Omar Khaled', 'email' => 'driver02@lamzya-ods.test'],
        ['username' => 'driver03', 'name' => 'Youssef Ali', 'email' => 'driver03@lamzya-ods.test'],
        ['username' => 'driver04', 'name' => 'Mahmoud Said', 'email' => 'driver04@lamzya-ods.test'],
        ['username' => 'driver05', 'name' => 'Karim Nabil', 'email' => 'driver05@lamzya-ods.test'],
        ['username' => 'driver06', 'name' => 'Mostafa Ibrahim', 'email' => 'driver06@lamzya-ods.test'],
        ['username' => 'driver07', 'name' => 'Tarek Fathy', 'email' => 'driver07@lamzya-ods.test'],
        ['username' => 'driver08', 'name' => 'Hossam Adel', 'email' => 'driver08@lamzya-ods.test'],
        ['username' => 'driver09', 'name' => 'Amr Salah', 'email' => 'driver09@lamzya-ods.test'],
        ['username' => 'driver10', 'name' => 'Walid Gamal', 'email' => 'driver10@lamzya-ods.test'],
        ['username' => 'driver11', 'name' => 'Sherif Magdy', 'email' => 'driver11@lamzya-ods.test'],
        ['username' => 'driver12', 'name' => 'Ramy Osama', 'email' => 'driver12@lamzya-ods.test'],
    ];

    public function run(): void
    {
        $password = Hash::make('password');

        foreach (self::DRIVERS as $driver) {
            $user = User::query()->updateOrCreate(
                ['username' => $driver['username']],
                [
                    'name' => $driver['name'],
                    'email' => $driver['email'],
                    'password' => $password,
                    'role' => UserRole::Driver,
                    'avatar' => 'https://i.pravatar.cc/150?u='.$driver['username'],
                    'is_active' => true,
                    'email_verified_at' => now(),
                ],
            );
            $user->syncRoles(['driver']);
        }

        $this->command?->info('Seeded '.count(self::DRIVERS).' drivers (password: password).');
    }
}
