<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CategoryStatus;
use App\Enums\OrderFeedbackStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\VariantStatus;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private ProductVariant $variant;

    private Customer $customer;

    private User $driver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->editor = User::query()->create([
            'name' => 'Order Editor',
            'username' => 'order_editor',
            'email' => 'order_editor@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Editor,
            'is_active' => true,
        ]);

        $this->driver = User::query()->create([
            'name' => 'Driver One',
            'username' => 'driver1',
            'email' => 'driver1@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Driver,
            'is_active' => true,
        ]);

        $category = Category::query()->create([
            'name' => 'Goods',
            'slug' => 'goods',
            'sort_order' => 0,
            'status' => CategoryStatus::Active,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Mug',
            'status' => ProductStatus::Active,
        ]);

        $this->variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'title' => 'Default',
            'sku' => 'MUG-ORD-1',
            'selling_price' => 100,
            'cost_price' => 40,
            'is_default' => true,
            'status' => VariantStatus::Active,
        ]);

        $this->customer = Customer::query()->create([
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane.order@example.com',
            'phone' => '+201000000001',
        ]);
    }

    public function test_can_create_order_with_snapshots_and_transition_status(): void
    {
        Sanctum::actingAs($this->editor);

        $create = $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'shopify_order_number' => '1001',
            'shopify_ordered_at' => '2026-07-30 14:30:00',
            'total_shipping' => 25,
            'shipment_method' => OrderShipmentMethod::InHouse->value,
            'driver_user_id' => $this->driver->id,
            'payment_method' => OrderPaymentMethod::Cash->value,
            'shipping_address' => [
                'address1' => '1 Test St',
                'city' => 'Cairo',
                'territory_code' => 'eg',
                'country' => 'Egypt',
            ],
            'items' => [
                [
                    'variant_id' => $this->variant->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.status', OrderStatus::New->value)
            ->assertJsonPath('data.display_name', '#1001')
            ->assertJsonPath('data.shopify_order_number', '1001')
            ->assertJsonPath('data.customer_snapshot.display_name', 'Jane Doe')
            ->assertJsonPath('data.shipping_address_snapshot.territory_code', 'EG')
            ->assertJsonPath('data.items.0.sku', 'MUG-ORD-1')
            ->assertJsonPath('data.items.0.quantity', 2);

        $this->assertNotNull($create->json('data.shopify_ordered_at'));

        $orderId = $create->json('data.id');

        $this->postJson("/api/orders/{$orderId}/status", [
            'status' => OrderStatus::Confirmed->value,
        ])->assertStatus(422);

        $this->postJson("/api/orders/{$orderId}/status", [
            'status' => OrderStatus::Confirmed->value,
            'note' => 'Customer confirmed',
            'delivery_date' => now()->addDay()->toDateString(),
        ])->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Confirmed->value)
            ->assertJsonPath('data.delivery_date', now()->addDay()->toDateString());

        $this->postJson("/api/orders/{$orderId}/status", [
            'status' => OrderStatus::Packaged->value,
        ])->assertOk();

        $this->postJson("/api/orders/{$orderId}/status", [
            'status' => OrderStatus::Fulfilled->value,
        ])->assertStatus(422);

        $this->postJson("/api/orders/{$orderId}/status", [
            'status' => OrderStatus::Fulfilled->value,
            'shipment_method' => OrderShipmentMethod::InHouse->value,
            'driver_user_id' => $this->driver->id,
            'delivery_date' => now()->addDays(2)->toDateString(),
        ])->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Fulfilled->value)
            ->assertJsonPath('data.shipment_method', OrderShipmentMethod::InHouse->value)
            ->assertJsonPath('data.driver_user_id', $this->driver->id);

        $this->postJson("/api/orders/{$orderId}/status", [
            'status' => OrderStatus::Paid->value,
        ])->assertStatus(422);

        $this->postJson("/api/orders/{$orderId}/status", [
            'status' => OrderStatus::Paid->value,
            'payment_method' => OrderPaymentMethod::Cash->value,
        ])->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Paid->value)
            ->assertJsonPath('data.payment_method', OrderPaymentMethod::Cash->value)
            ->assertJsonPath('data.is_paid', true);

        $this->assertDatabaseHas('app_logs', [
            'loggable_id' => $orderId,
            'loggable_type' => \App\Models\Order::class,
            'type' => 'info',
            'title' => 'Order set to Paid',
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'is_paid' => 1,
        ]);

        $this->putJson("/api/orders/{$orderId}/feedback", [
            'feedback_status' => OrderFeedbackStatus::Positive->value,
            'feedback_note' => 'Great delivery',
        ])->assertOk()
            ->assertJsonPath('data.feedback_status', OrderFeedbackStatus::Positive->value)
            ->assertJsonPath('data.is_closed', true);
    }

    public function test_feedback_only_allowed_when_order_is_closed(): void
    {
        Sanctum::actingAs($this->editor);

        $orderId = $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
        ])->json('data.id');

        $this->putJson("/api/orders/{$orderId}/feedback", [
            'feedback_status' => OrderFeedbackStatus::Negative->value,
        ])->assertStatus(422);
    }

    public function test_rejects_invalid_payment_for_shipment_and_invalid_transition(): void
    {
        Sanctum::actingAs($this->editor);

        $create = $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'shipment_method' => OrderShipmentMethod::Bosta->value,
            'payment_method' => OrderPaymentMethod::Cash->value,
            'items' => [
                ['variant_id' => $this->variant->id, 'quantity' => 1],
            ],
        ]);

        $create->assertStatus(422);

        $prepaidBosta = $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'shipment_method' => OrderShipmentMethod::Bosta->value,
            'payment_method' => OrderPaymentMethod::ShopifyPrepaid->value,
            'items' => [
                ['variant_id' => $this->variant->id, 'quantity' => 1],
            ],
        ]);

        $prepaidBosta->assertCreated()
            ->assertJsonPath('data.shipment_method', OrderShipmentMethod::Bosta->value)
            ->assertJsonPath('data.payment_method', OrderPaymentMethod::ShopifyPrepaid->value)
            ->assertJsonPath('data.is_paid', true);

        $ok = $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'items' => [
                ['variant_id' => $this->variant->id, 'quantity' => 1],
            ],
        ])->assertCreated();

        $orderId = $ok->json('data.id');

        $this->postJson("/api/orders/{$orderId}/status", [
            'status' => OrderStatus::NoAnswer->value,
        ])->assertOk()->assertJsonPath('data.status', OrderStatus::NoAnswer->value);

        $this->postJson("/api/orders/{$orderId}/status", [
            'status' => OrderStatus::OnHold->value,
        ])->assertOk()->assertJsonPath('data.status', OrderStatus::OnHold->value);

        $this->postJson("/api/orders/{$orderId}/status", [
            'status' => OrderStatus::Paid->value,
        ])->assertStatus(422);
    }

    public function test_driver_only_sees_assigned_orders(): void
    {
        Sanctum::actingAs($this->editor);

        $assigned = $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'shipment_method' => OrderShipmentMethod::InHouse->value,
            'driver_user_id' => $this->driver->id,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
        ])->json('data.id');

        $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
        ])->assertCreated();

        Sanctum::actingAs($this->driver);

        $list = $this->getJson('/api/orders')->assertOk();
        $this->assertCount(1, $list->json('data'));
        $this->assertSame($assigned, $list->json('data.0.id'));
    }

    public function test_daily_assignment_filters_and_stats(): void
    {
        Sanctum::actingAs($this->editor);

        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();

        $pending = $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'delivery_date' => $today,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
        ])->assertCreated()->json('data');

        $assigned = $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'delivery_date' => $today,
            'shipment_method' => OrderShipmentMethod::InHouse->value,
            'driver_user_id' => $this->driver->id,
            'payment_method' => OrderPaymentMethod::Cash->value,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
        ])->assertCreated()->json('data');

        $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'delivery_date' => $tomorrow,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
        ])->assertCreated();

        $this->assertFalse($pending['assignment_complete']);
        $this->assertTrue($assigned['assignment_complete']);

        $dayList = $this->getJson('/api/orders?delivery_date='.$today.'&per_page=50')->assertOk();
        $this->assertCount(2, $dayList->json('data'));

        $pendingList = $this->getJson('/api/orders?delivery_date='.$today.'&assignment=pending')->assertOk();
        $this->assertCount(1, $pendingList->json('data'));
        $this->assertSame($pending['id'], $pendingList->json('data.0.id'));

        $assignedList = $this->getJson('/api/orders?delivery_date='.$today.'&assignment=assigned')->assertOk();
        $this->assertCount(1, $assignedList->json('data'));
        $this->assertSame($assigned['id'], $assignedList->json('data.0.id'));

        $stats = $this->getJson('/api/orders/assignment-stats?delivery_date='.$today)
            ->assertOk()
            ->json('data');

        $this->assertSame($today, $stats['delivery_date']);
        $this->assertSame(2, $stats['total']);
        $this->assertSame(1, $stats['pending']);
        $this->assertSame(1, $stats['assigned']);
        $this->assertSame(1, $stats['in_house']);
        $this->assertSame(0, $stats['bosta']);
    }

    public function test_bulk_status_transition_requires_same_status_and_applies_shared_payload(): void
    {
        Sanctum::actingAs($this->editor);

        $first = $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');

        $second = $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');

        $deliveryDate = now()->addDay()->toDateString();

        $this->postJson('/api/orders/bulk-status', [
            'order_ids' => [$first, $second],
            'status' => OrderStatus::Confirmed->value,
            'delivery_date' => $deliveryDate,
        ])->assertOk()
            ->assertJsonPath('data.0.status', OrderStatus::Confirmed->value)
            ->assertJsonPath('data.1.status', OrderStatus::Confirmed->value);

        $this->postJson('/api/orders/bulk-status', [
            'order_ids' => [$first, $second],
            'status' => OrderStatus::Packaged->value,
        ])->assertOk()
            ->assertJsonPath('data.0.status', OrderStatus::Packaged->value)
            ->assertJsonPath('data.1.status', OrderStatus::Packaged->value);

        $third = $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/orders/bulk-status', [
            'order_ids' => [$first, $third],
            'status' => OrderStatus::Fulfilled->value,
            'shipment_method' => OrderShipmentMethod::InHouse->value,
            'driver_user_id' => $this->driver->id,
            'delivery_date' => $deliveryDate,
        ])->assertStatus(422);

        $this->postJson('/api/orders/bulk-status', [
            'order_ids' => [$first, $second],
            'status' => OrderStatus::Fulfilled->value,
            'shipment_method' => OrderShipmentMethod::InHouse->value,
            'driver_user_id' => $this->driver->id,
            'delivery_date' => $deliveryDate,
        ])->assertOk()
            ->assertJsonPath('data.0.status', OrderStatus::Fulfilled->value)
            ->assertJsonPath('data.1.driver_user_id', $this->driver->id);

        $this->postJson('/api/orders/bulk-status', [
            'order_ids' => [$first, $second],
            'status' => OrderStatus::Paid->value,
        ])->assertStatus(422);

        $this->postJson('/api/orders/bulk-status', [
            'order_ids' => [$first, $second],
            'status' => OrderStatus::Paid->value,
            'payment_method' => OrderPaymentMethod::Cash->value,
        ])->assertOk()
            ->assertJsonPath('data.0.status', OrderStatus::Paid->value)
            ->assertJsonPath('data.1.payment_method', OrderPaymentMethod::Cash->value);
    }

    public function test_is_paid_follows_payment_method_and_manual_toggle(): void
    {
        Sanctum::actingAs($this->editor);

        $orderId = $this->postJson('/api/orders', [
            'customer_id' => $this->customer->id,
            'shipment_method' => OrderShipmentMethod::InHouse->value,
            'driver_user_id' => $this->driver->id,
            'payment_method' => OrderPaymentMethod::Cash->value,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
        ])->assertCreated()
            ->assertJsonPath('data.is_paid', false)
            ->json('data.id');

        $this->putJson("/api/orders/{$orderId}", [
            'payment_method' => OrderPaymentMethod::Cash->value,
            'is_paid' => true,
        ])->assertOk()
            ->assertJsonPath('data.is_paid', true);

        $this->putJson("/api/orders/{$orderId}", [
            'payment_method' => OrderPaymentMethod::ShopifyPrepaid->value,
            'is_paid' => false,
        ])->assertStatus(422);

        $this->putJson("/api/orders/{$orderId}", [
            'payment_method' => OrderPaymentMethod::ShopifyPrepaid->value,
        ])->assertOk()
            ->assertJsonPath('data.is_paid', true);
    }
}
