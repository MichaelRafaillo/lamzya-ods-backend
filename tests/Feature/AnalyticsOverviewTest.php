<?php

declare(strict_types=1);

namespace Tests\Feature;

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
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnalyticsOverviewTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private ProductVariant $variant;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->editor = User::query()->create([
            'name' => 'Analytics Editor',
            'username' => 'analytics_editor',
            'email' => 'analytics_editor@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Editor,
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'name' => 'Silver Band',
            'status' => ProductStatus::Active,
        ]);

        $this->variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'title' => 'Default',
            'sku' => 'SLV-AN-1',
            'selling_price' => 200,
            'cost_price' => 80,
            'is_default' => true,
            'status' => VariantStatus::Active,
        ]);

        $this->customer = Customer::query()->create([
            'first_name' => 'Ana',
            'last_name' => 'Lytics',
            'email' => 'ana@example.com',
            'phone' => '+201111111111',
        ]);
    }

    public function test_storefront_can_ingest_analytics_events(): void
    {
        $visitor = (string) Str::uuid();
        $session = (string) Str::uuid();

        $this->postJson('/api/v1/storefront/analytics/events', [
            'events' => [
                [
                    'visitor_id' => $visitor,
                    'session_id' => $session,
                    'event' => 'page_view',
                    'path' => '/products',
                ],
                [
                    'visitor_id' => $visitor,
                    'session_id' => $session,
                    'event' => 'product_view',
                    'product_id' => $this->variant->product_id,
                    'path' => '/products/silver-band',
                ],
            ],
        ])->assertStatus(202)
            ->assertJsonPath('data.accepted', 2);

        $this->assertDatabaseCount('analytics_events', 2);
    }

    public function test_ingest_rejects_invalid_event_names(): void
    {
        $this->postJson('/api/v1/storefront/analytics/events', [
            'events' => [
                [
                    'visitor_id' => (string) Str::uuid(),
                    'session_id' => (string) Str::uuid(),
                    'event' => 'not_a_real_event',
                ],
            ],
        ])->assertStatus(422);
    }

    public function test_admin_overview_returns_sales_and_session_kpis(): void
    {
        Sanctum::actingAs($this->editor);

        $day = now()->toDateString();
        $service = app(OrderService::class);

        $service->create([
            'customer_id' => $this->customer->id,
            'delivery_date' => $day,
            'ordered_at' => now()->toDateTimeString(),
            'shipment_method' => OrderShipmentMethod::InHouse->value,
            'items' => [
                ['variant_id' => $this->variant->id, 'quantity' => 2],
            ],
            'shipping_address' => [
                'address1' => '1 Analytics St',
                'city' => 'Cairo',
                'territory_code' => 'EG',
                'country' => 'Egypt',
            ],
        ], $this->editor);

        AnalyticsEvent::query()->create([
            'occurred_at' => now(),
            'visitor_id' => (string) Str::uuid(),
            'session_id' => (string) Str::uuid(),
            'device_type' => 'mobile',
            'event' => 'page_view',
            'path' => '/',
        ]);
        AnalyticsEvent::query()->create([
            'occurred_at' => now(),
            'visitor_id' => (string) Str::uuid(),
            'session_id' => (string) Str::uuid(),
            'device_type' => 'desktop',
            'event' => 'page_view',
            'path' => '/collections',
        ]);

        $response = $this->getJson('/api/v1/admin/analytics/overview?start_date='.$day.'&end_date='.$day)
            ->assertOk();

        $response->assertJsonPath('data.kpis.sessions.value', 2)
            ->assertJsonPath('data.kpis.orders_count.value', 1)
            ->assertJsonPath('data.kpis.conversion_rate.value', 50)
            ->assertJsonCount(1, 'data.total_sales_over_time')
            ->assertJsonCount(1, 'data.sales_by_product')
            ->assertJsonPath('data.sessions_by_device.0.key', 'mobile')
            ->assertJsonPath('data.sessions_by_device.0.sessions', 1)
            ->assertJsonPath('data.sessions_by_device.2.key', 'desktop')
            ->assertJsonPath('data.sessions_by_device.2.sessions', 1);

        $this->assertSame('Silver Band', $response->json('data.sales_by_product.0.title'));
        $this->assertNotEmpty($response->json('data.total_sales_breakdown'));
        $this->assertSame('400.00', $response->json('data.kpis.average_order_value.value'));
    }

    public function test_sessions_over_time_report_returns_rows_and_totals(): void
    {
        Sanctum::actingAs($this->editor);

        $day = now()->toDateString();
        $visitorA = (string) Str::uuid();
        $visitorB = (string) Str::uuid();
        $sessionA = (string) Str::uuid();
        $sessionB = (string) Str::uuid();

        AnalyticsEvent::query()->create([
            'occurred_at' => now(),
            'visitor_id' => $visitorA,
            'session_id' => $sessionA,
            'event' => 'page_view',
            'path' => '/',
        ]);
        AnalyticsEvent::query()->create([
            'occurred_at' => now(),
            'visitor_id' => $visitorA,
            'session_id' => $sessionA,
            'event' => 'product_view',
            'path' => '/products/silver-band',
        ]);
        AnalyticsEvent::query()->create([
            'occurred_at' => now(),
            'visitor_id' => $visitorB,
            'session_id' => $sessionB,
            'event' => 'page_view',
            'path' => '/collections',
        ]);

        $response = $this->getJson(
            '/api/v1/admin/analytics/reports/sessions-over-time?start_date='.$day.'&end_date='.$day.'&metrics=sessions,visitors',
        )->assertOk();

        $response
            ->assertJsonPath('data.key', 'sessions-over-time')
            ->assertJsonPath('data.totals.sessions', 2)
            ->assertJsonPath('data.totals.visitors', 2)
            ->assertJsonPath('data.metrics.0', 'sessions')
            ->assertJsonPath('data.metrics.1', 'visitors')
            ->assertJsonCount(1, 'data.rows');

        $this->assertSame(2, $response->json('data.rows.0.sessions'));
        $this->assertSame(2, $response->json('data.rows.0.visitors'));
    }

    public function test_reports_catalog_lists_known_reports(): void
    {
        Sanctum::actingAs($this->editor);

        $this->getJson('/api/v1/admin/analytics/reports')
            ->assertOk()
            ->assertJsonFragment(['key' => 'sessions-over-time'])
            ->assertJsonFragment(['key' => 'sessions-by-device-type'])
            ->assertJsonFragment(['key' => 'total-sales-over-time']);
    }

    public function test_sessions_by_device_type_report(): void
    {
        Sanctum::actingAs($this->editor);

        $day = now()->toDateString();
        $sessionMobile = (string) Str::uuid();
        $sessionTablet = (string) Str::uuid();

        AnalyticsEvent::query()->create([
            'occurred_at' => now(),
            'visitor_id' => (string) Str::uuid(),
            'session_id' => $sessionMobile,
            'device_type' => 'mobile',
            'event' => 'page_view',
            'path' => '/',
        ]);
        AnalyticsEvent::query()->create([
            'occurred_at' => now()->addSecond(),
            'visitor_id' => (string) Str::uuid(),
            'session_id' => $sessionMobile,
            'device_type' => 'desktop',
            'event' => 'product_view',
            'path' => '/products/a',
        ]);
        AnalyticsEvent::query()->create([
            'occurred_at' => now(),
            'visitor_id' => (string) Str::uuid(),
            'session_id' => $sessionTablet,
            'device_type' => 'tablet',
            'event' => 'page_view',
            'path' => '/collections',
        ]);

        $response = $this->getJson(
            '/api/v1/admin/analytics/reports/sessions-by-device-type?start_date='.$day.'&end_date='.$day.'&dimension=device_type',
        )->assertOk();

        $response
            ->assertJsonPath('data.key', 'sessions-by-device-type')
            ->assertJsonPath('data.dimension', 'device_type')
            ->assertJsonPath('data.visualization', 'donut')
            ->assertJsonPath('data.totals.sessions', 2);

        $rows = collect($response->json('data.rows'))->keyBy('device_type');
        $this->assertSame(1, $rows->get('mobile')['sessions']);
        $this->assertSame(1, $rows->get('tablet')['sessions']);
        $this->assertSame(0, $rows->get('desktop')['sessions']);
    }
}
