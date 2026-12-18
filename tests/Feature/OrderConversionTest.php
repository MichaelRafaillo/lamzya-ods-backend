<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AnalyticsEventType;
use App\Enums\OrderShipmentMethod;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\VariantStatus;
use App\Models\AnalyticsEvent;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderConversionTest extends TestCase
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
            'name' => 'Conversion Candle',
            'slug' => 'conversion-candle',
            'status' => ProductStatus::Active,
        ]);

        $this->variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'CONV-1',
            'title' => 'Default',
            'selling_price' => 150,
            'cost_price' => 40,
            'status' => VariantStatus::Active,
            'is_default' => true,
        ]);

        $this->customer = Customer::query()->create([
            'first_name' => 'Maha',
            'last_name' => 'Hany',
            'email' => 'maha.conversion@example.com',
            'phone' => '+201015350318',
        ]);
    }

    public function test_order_show_includes_conversion_summary_from_analytics(): void
    {
        $order = app(OrderService::class)->create([
            'customer_id' => $this->customer->id,
            'shipment_method' => OrderShipmentMethod::InHouse->value,
            'items' => [
                ['variant_id' => $this->variant->id, 'quantity' => 1],
            ],
            'shipping_address' => [
                'address1' => '1 Nile St',
                'city' => 'Cairo',
                'territory_code' => 'EG',
                'country' => 'Egypt',
            ],
        ], $this->admin);

        $visitor = (string) Str::uuid();
        $sessionA = (string) Str::uuid();
        $sessionB = (string) Str::uuid();

        AnalyticsEvent::query()->create([
            'occurred_at' => $order->created_at->copy()->subDays(3),
            'visitor_id' => $visitor,
            'session_id' => $sessionA,
            'event' => AnalyticsEventType::PageView,
            'path' => '/collections/glow',
            'meta' => [
                'utm_source' => 'instagram',
                'utm_medium' => 'social',
            ],
        ]);

        AnalyticsEvent::query()->create([
            'occurred_at' => $order->created_at->copy()->subDay(),
            'visitor_id' => $visitor,
            'session_id' => $sessionB,
            'event' => AnalyticsEventType::PageView,
            'path' => '/products/conversion-candle',
            'meta' => [],
        ]);

        AnalyticsEvent::query()->create([
            'occurred_at' => $order->created_at,
            'visitor_id' => $visitor,
            'session_id' => $sessionB,
            'event' => AnalyticsEventType::Purchase,
            'path' => '/checkout',
            'order_id' => $order->id,
            'customer_id' => $this->customer->id,
            'meta' => ['source' => 'server'],
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.conversion.fraud_risk', 'Not available')
            ->assertJsonPath('data.conversion.session_count', 2)
            ->assertJsonPath('data.conversion.first_session', 'instagram / social')
            ->assertJsonPath('data.conversion.source', 'instagram / social')
            ->assertJsonPath('data.conversion.landing_page', '/collections/glow')
            ->assertJsonPath('data.conversion.sessions_label', '2 sessions over 4 days');
    }

    public function test_order_show_conversion_empty_when_no_analytics(): void
    {
        $order = app(OrderService::class)->create([
            'customer_id' => $this->customer->id,
            'shipment_method' => OrderShipmentMethod::InHouse->value,
            'items' => [
                ['variant_id' => $this->variant->id, 'quantity' => 1],
            ],
            'shipping_address' => [
                'address1' => '1 Nile St',
                'city' => 'Cairo',
                'territory_code' => 'EG',
                'country' => 'Egypt',
            ],
        ], $this->admin);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.conversion.fraud_risk', 'Not available')
            ->assertJsonPath('data.conversion.session_count', 0)
            ->assertJsonPath('data.conversion.sessions_label', null)
            ->assertJsonPath('data.conversion.landing_page', null)
            ->assertJsonPath('data.conversion.source', null);
    }
}
