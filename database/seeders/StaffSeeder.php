<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class StaffSeeder extends Seeder
{
    /**
     * @var list<array{username: string, name: string, email: string, role: UserRole}>
     */
    private const STAFF = [
        ['username' => 'nada.ops', 'name' => 'Nada El-Sayed', 'email' => 'nada.ops@lamzya-ods.test', 'role' => UserRole::Moderator],
        ['username' => 'karim.catalog', 'name' => 'Karim Fouad', 'email' => 'karim.catalog@lamzya-ods.test', 'role' => UserRole::Editor],
        ['username' => 'salma.cms', 'name' => 'Salma Magdy', 'email' => 'salma.cms@lamzya-ods.test', 'role' => UserRole::Editor],
        ['username' => 'hassan.stock', 'name' => 'Hassan Abdelrahman', 'email' => 'hassan.stock@lamzya-ods.test', 'role' => UserRole::InventoryUser],
        ['username' => 'mariam.stock', 'name' => 'Mariam Lotfy', 'email' => 'mariam.stock@lamzya-ods.test', 'role' => UserRole::InventoryUser],
        ['username' => 'yara.cx', 'name' => 'Yara Nasser', 'email' => 'yara.cx@lamzya-ods.test', 'role' => UserRole::Moderator],
    ];

    public function run(): void
    {
        $password = Hash::make('password');

        User::query()
            ->whereIn('username', ['tuser_debug', 'tuser_debug2', 'tuser_8vbpag'])
            ->delete();

        foreach (self::STAFF as $row) {
            $user = User::query()->updateOrCreate(
                ['username' => $row['username']],
                [
                    'name' => $row['name'],
                    'email' => $row['email'],
                    'password' => $password,
                    'role' => $row['role'],
                    'avatar' => 'https://i.pravatar.cc/150?u='.$row['username'],
                    'is_active' => true,
                    'email_verified_at' => now(),
                ],
            );
            $user->syncRoles([$row['role']->value]);
        }
    }
}
