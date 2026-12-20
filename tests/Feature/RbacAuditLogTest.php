<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\RbacAuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RbacAuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_list_readable_audit_logs_with_summary(): void
    {
        $admin = User::query()->create([
            'name' => 'Audit Admin',
            'username' => 'audit_admin',
            'email' => 'audit_admin@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);

        $role = Role::query()->where('name', 'administrator')->firstOrFail();

        RbacAuditLog::query()->create([
            'actor_id' => $admin->id,
            'action' => 'role.updated',
            'subject_type' => $role->getMorphClass(),
            'subject_id' => $role->id,
            'meta' => [
                'name' => 'administrator',
                'permissions' => ['roles.view', 'users.view'],
            ],
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/rbac-audit-logs?search=administrator&action=role.updated')
            ->assertOk()
            ->assertJsonPath('data.0.action', 'role.updated')
            ->assertJsonPath('data.0.actor.username', 'audit_admin')
            ->assertJsonPath('data.0.subject.type', 'role')
            ->assertJsonFragment(['roles.view'])
            ->assertJsonPath('summary.role_changes', 1);
    }

    public function test_deleted_user_events_remain_readable_and_filterable(): void
    {
        $admin = User::query()->create([
            'name' => 'Audit Admin',
            'username' => 'audit_admin',
            'email' => 'audit_admin@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);

        RbacAuditLog::query()->create([
            'actor_id' => $admin->id,
            'action' => 'user.active_changed',
            'subject_type' => User::class,
            'subject_id' => 999,
            'meta' => [
                'name' => 'Former Staff',
                'username' => 'former.staff',
                'is_active' => false,
            ],
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/rbac-audit-logs?category=users&search=Former')
            ->assertOk()
            ->assertJsonPath('data.0.action', 'user.active_changed')
            ->assertJsonPath('data.0.subject.label', 'Former Staff')
            ->assertJsonPath('data.0.subject.username', 'former.staff')
            ->assertJsonPath('summary.access_changes', 1);
    }
}
