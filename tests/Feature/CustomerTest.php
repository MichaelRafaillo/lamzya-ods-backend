<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\EmailMarketingState;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_create_update_and_delete_customer_with_addresses(): void
    {
        $actor = User::query()->create([
            'name' => 'Catalog Editor',
            'username' => 'editor_cust',
            'email' => 'editor_cust@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Editor,
            'is_active' => true,
        ]);

        Sanctum::actingAs($actor);

        $create = $this->postJson('/api/customers', [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane.customer@example.com',
            'email_marketing_state' => EmailMarketingState::Subscribed->value,
            'phone' => '+16135551111',
            'tags' => ['vip'],
            'addresses' => [
                [
                    'first_name' => 'Jane',
                    'last_name' => 'Doe',
                    'address1' => '123 Main',
                    'city' => 'Ottawa',
                    'province' => 'Ontario',
                    'zip' => 'K1A 0B1',
                    'territory_code' => 'ca',
                    'zone_code' => 'on',
                    'country' => 'Canada',
                    'is_default' => true,
                ],
            ],
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.display_name', 'Jane Doe')
            ->assertJsonPath('data.addresses.0.territory_code', 'CA')
            ->assertJsonPath('data.addresses.0.is_default', true);

        $customerId = $create->json('data.id');
        $addressId = $create->json('data.addresses.0.id');

        $update = $this->putJson("/api/customers/{$customerId}", [
            'first_name' => 'Jane',
            'last_name' => 'Smith',
            'email' => 'jane.customer@example.com',
            'email_marketing_state' => EmailMarketingState::NotSubscribed->value,
            'phone' => '+16135551111',
            'tags' => ['vip', 'local'],
            'addresses' => [
                [
                    'id' => $addressId,
                    'first_name' => 'Jane',
                    'last_name' => 'Smith',
                    'address1' => '123 Main',
                    'city' => 'Ottawa',
                    'province' => 'Ontario',
                    'zip' => 'K1A 0B1',
                    'territory_code' => 'CA',
                    'zone_code' => 'ON',
                    'country' => 'Canada',
                    'is_default' => false,
                ],
                [
                    'first_name' => 'Jane',
                    'last_name' => 'Smith',
                    'address1' => '200 Queen',
                    'city' => 'Toronto',
                    'province' => 'Ontario',
                    'zip' => 'M5H 2N2',
                    'territory_code' => 'CA',
                    'zone_code' => 'ON',
                    'country' => 'Canada',
                    'is_default' => true,
                ],
            ],
        ]);

        $update->assertOk()
            ->assertJsonPath('data.last_name', 'Smith')
            ->assertJsonPath('data.addresses.1.is_default', true)
            ->assertJsonCount(2, 'data.addresses');

        $this->assertDatabaseHas('customers', [
            'id' => $customerId,
            'last_name' => 'Smith',
            'email_marketing_state' => EmailMarketingState::NotSubscribed->value,
        ]);

        $this->assertSame(
            $update->json('data.default_address_id'),
            $update->json('data.addresses.1.id'),
        );

        $this->getJson("/api/customers/{$customerId}")
            ->assertOk()
            ->assertJsonCount(2, 'data.addresses');

        $this->deleteJson("/api/customers/{$customerId}")
            ->assertOk();

        $this->assertDatabaseMissing('customers', ['id' => $customerId]);
        $this->assertDatabaseCount('customer_addresses', 0);
    }

    public function test_list_can_filter_linked_to_shopify(): void
    {
        $actor = User::query()->create([
            'name' => 'Admin',
            'username' => 'admin_cust',
            'email' => 'admin_cust@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);

        Customer::factory()->create([
            'email' => 'local@example.com',
            'shopify_gid' => null,
        ]);

        Customer::factory()->linkedToShopify()->create([
            'email' => 'linked@example.com',
        ]);

        Sanctum::actingAs($actor);

        $this->getJson('/api/customers?linked_to_shopify=true')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'linked@example.com');
    }
}
