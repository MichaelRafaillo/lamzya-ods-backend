<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $editor;

    private User $driver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::query()->create([
            'name' => 'RBAC Admin',
            'username' => 'rbac_admin',
            'email' => 'rbac_admin@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);

        $this->editor = User::query()->create([
            'name' => 'RBAC Editor',
            'username' => 'rbac_editor',
            'email' => 'rbac_editor@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Editor,
            'is_active' => true,
        ]);

        $this->driver = User::query()->create([
            'name' => 'RBAC Driver',
            'username' => 'rbac_driver',
            'email' => 'rbac_driver@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Driver,
            'is_active' => true,
        ]);
    }

    public function test_auth_me_includes_roles_and_permissions(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role', 'administrator')
            ->assertJsonFragment(['name' => 'administrator'])
            ->assertJsonFragment(['roles.view']);
    }

    public function test_editor_cannot_manage_ai_settings(): void
    {
        Sanctum::actingAs($this->editor);

        $this->getJson('/api/ai/settings')->assertForbidden();
    }

    public function test_editor_cannot_list_roles(): void
    {
        Sanctum::actingAs($this->editor);

        $this->getJson('/api/roles')->assertForbidden();
    }

    public function test_admin_can_create_custom_role(): void
    {
        Sanctum::actingAs($this->admin);

        $response = $this->postJson('/api/roles', [
            'label' => 'Catalog Viewer',
            'description' => 'View-only catalog',
            'permissions' => ['products.view', 'collections.view', 'dashboard.view'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.label', 'Catalog Viewer');

        $this->assertDatabaseHas('roles', [
            'label' => 'Catalog Viewer',
            'is_system' => false,
        ]);
    }

    public function test_cannot_delete_system_role(): void
    {
        Sanctum::actingAs($this->admin);

        $role = Role::query()->where('name', 'editor')->firstOrFail();

        $this->deleteJson('/api/roles/'.$role->id)->assertForbidden();
    }

    public function test_cannot_remove_last_administrator(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson('/api/users/'.$this->admin->id, [
            'roles' => ['editor'],
        ])->assertStatus(422);
    }

    public function test_non_admin_cannot_assign_administrator_role(): void
    {
        $moderator = User::query()->create([
            'name' => 'RBAC Mod',
            'username' => 'rbac_mod',
            'email' => 'rbac_mod@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Moderator,
            'is_active' => true,
        ]);

        Sanctum::actingAs($moderator);

        $this->putJson('/api/users/'.$this->editor->id, [
            'name' => $this->editor->name,
            'username' => $this->editor->username,
            'email' => $this->editor->email,
            'roles' => ['administrator'],
        ])->assertStatus(422);
    }

    public function test_driver_has_orders_view_but_not_dashboard(): void
    {
        $this->assertTrue($this->driver->can('orders.view'));
        $this->assertFalse($this->driver->can('dashboard.view'));
        $this->assertTrue($this->driver->isDriver());
        $this->assertFalse($this->driver->canAccessStaffApp());
    }

    public function test_editor_can_view_products_but_not_manage_inventory_write(): void
    {
        $this->assertTrue($this->editor->can('products.view'));
        $this->assertTrue($this->editor->can('products.create'));
        $this->assertFalse($this->editor->can('inventory_transfers.approve'));
        $this->assertFalse($this->editor->can('users.create'));
    }

    public function test_role_options_endpoint_lists_active_roles(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/role-options')
            ->assertOk()
            ->assertJsonFragment(['value' => 'administrator'])
            ->assertJsonFragment(['value' => 'editor']);
    }
}
