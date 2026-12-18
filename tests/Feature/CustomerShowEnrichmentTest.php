<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderShipmentMethod;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\VariantStatus;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerShowEnrichmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $customer;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'name' => 'Eternal Seduction',
            'slug' => 'eternal-seduction',
            'status' => ProductStatus::Active,
        ]);

        $this->variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'ES-30',
            'title' => '30 ml',
            'selling_price' => 500,
            'cost_price' => 100,
            'status' => VariantStatus::Active,
            'is_default' => true,
        ]);

        $this->customer = Customer::query()->create([
            'first_name' => 'Toka',
            'last_name' => 'Elhamzawy',
            'email' => 'toka@example.com',
            'phone' => '+201000000111',
        ]);
    }

    public function test_customer_show_returns_stats_and_last_order(): void
    {
        $order = app(OrderService::class)->create([
            'customer_id' => $this->customer->id,
            'shipment_method' => OrderShipmentMethod::InHouse->value,
            'items' => [
                ['variant_id' => $this->variant->id, 'quantity' => 2],
            ],
            'shipping_address' => [
                'address1' => 'Villa 67',
                'city' => 'Cairo',
                'territory_code' => 'EG',
                'country' => 'Egypt',
            ],
        ], $this->admin);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/customers/{$this->customer->id}")
            ->assertOk()
            ->assertJsonPath('data.orders_count', 1)
            ->assertJsonPath('data.amount_spent', '1000.00')
            ->assertJsonPath('data.last_order.id', $order->id)
            ->assertJsonPath('data.last_order.items.0.title', 'Eternal Seduction')
            ->assertJsonStructure([
                'data' => [
                    'app_logs',
                    'last_order' => [
                        'items' => [
                            ['id', 'title', 'quantity', 'unit_price', 'line_total', 'image_url'],
                        ],
                    ],
                ],
            ]);
    }

    public function test_customer_show_without_orders_returns_zero_stats(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/customers/{$this->customer->id}")
            ->assertOk()
            ->assertJsonPath('data.orders_count', 0)
            ->assertJsonPath('data.amount_spent', '0.00')
            ->assertJsonPath('data.last_order', null);
    }

    public function test_customer_comment_appears_in_app_logs(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/customers/{$this->customer->id}/comments", [
                'description' => 'Called customer about delivery window.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.app_logs.0.type', 'comment')
            ->assertJsonPath('data.app_logs.0.description', 'Called customer about delivery window.');
    }
}
