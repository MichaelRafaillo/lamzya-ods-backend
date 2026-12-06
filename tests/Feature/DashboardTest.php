<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CategoryStatus;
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
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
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
            'name' => 'Dash Editor',
            'username' => 'dash_editor',
            'email' => 'dash_editor@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Editor,
            'is_active' => true,
        ]);

        $this->driver = User::query()->create([
            'name' => 'Dash Driver',
            'username' => 'dash_driver',
            'email' => 'dash_driver@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Driver,
            'is_active' => true,
        ]);

        $category = Category::query()->create([
            'name' => 'Goods',
            'slug' => 'goods-dash',
            'sort_order' => 0,
            'status' => CategoryStatus::Active,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Dash Mug',
            'status' => ProductStatus::Active,
        ]);

        $this->variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'title' => 'Default',
            'sku' => 'MUG-DASH-1',
            'selling_price' => 150,
            'cost_price' => 40,
            'is_default' => true,
            'status' => VariantStatus::Active,
        ]);

        $this->customer = Customer::query()->create([
            'first_name' => 'Dash',
            'last_name' => 'Customer',
            'email' => 'dash.customer@example.com',
            'phone' => '+201000000099',
        ]);
    }

    public function test_daily_dashboard_returns_kpis_and_trends(): void
    {
        Sanctum::actingAs($this->editor);

        $day = now()->toDateString();
        $service = app(OrderService::class);

        $order = $service->create([
            'customer_id' => $this->customer->id,
            'delivery_date' => $day,
            'shopify_order_number' => '8801',
            'shopify_ordered_at' => now()->toDateTimeString(),
            'shipment_method' => OrderShipmentMethod::InHouse->value,
            'driver_user_id' => $this->driver->id,
            'items' => [
                ['variant_id' => $this->variant->id, 'quantity' => 2],
            ],
            'shipping_address' => [
                'address1' => '1 Dash St',
                'city' => 'Cairo',
                'territory_code' => 'EG',
                'country' => 'Egypt',
            ],
        ], $this->editor);

        $service->transitionStatus(
            $order,
            OrderStatus::Confirmed,
            $this->editor,
            null,
            [
                'delivery_date' => $day,
                'packaging_note' => 'Handle with care',
            ],
        );

        $response = $this->getJson('/api/dashboard/daily?start_date='.$day.'&end_date='.$day);

        $response->assertOk()
            ->assertJsonPath('data.start_date', $day)
            ->assertJsonPath('data.end_date', $day)
            ->assertJsonPath('data.kpis.delivery_orders', 1)
            ->assertJsonPath('data.kpis.placed_orders', 1)
            ->assertJsonPath('data.kpis.confirmed', 1)
            ->assertJsonPath('data.by_shipment.in_house', 1)
            ->assertJsonCount(1, 'data.delivery_trend')
            ->assertJsonCount(1, 'data.placed_trend');
    }
}
