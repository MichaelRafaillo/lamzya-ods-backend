<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Enums\SalesChannelConnectionStatus;
use App\Enums\UserRole;
use App\Enums\VariantStatus;
use App\Jobs\DeliverChannelEventJob;
use App\Jobs\RefreshChannelTokenJob;
use App\Jobs\RefreshExpiringChannelTokensJob;
use App\Jobs\SyncChannelProductJob;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesChannelAsset;
use App\Models\SalesChannelConnection;
use App\Models\SalesChannelCredential;
use App\Models\SalesChannelEventDelivery;
use App\Models\SalesChannelProductLink;
use App\Services\SalesChannels\ChannelManager;
use App\Services\SalesChannels\Tracking\CommerceEventBus;
use Database\Seeders\SalesChannelProviderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SalesChannelsTest extends TestCase
{
    use RefreshDatabase;

    private \App\Models\User $admin;

    private \App\Models\User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SalesChannelProviderSeeder::class);

        $this->admin = \App\Models\User::query()->create([
            'name' => 'SC Admin',
            'username' => 'sc_admin',
            'email' => 'sc_admin@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);
        // Explicitly sync roles in case afterCommit doesn't fire in test transaction context
        $this->admin->syncRoles(['administrator']);

        $this->editor = \App\Models\User::query()->create([
            'name' => 'SC Editor',
            'username' => 'sc_editor',
            'email' => 'sc_editor@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Editor,
            'is_active' => true,
        ]);
        // Editor has no sales_channels.* permissions
        $this->editor->syncRoles(['editor']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 1. Admin can list sales channels (meta / google / tiktok present)
    // ─────────────────────────────────────────────────────────────────────────

    public function test_admin_can_list_sales_channels(): void
    {
        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/sales-channels');

        $response->assertOk();

        $keys = collect($response->json('data'))->pluck('key')->all();
        $this->assertContains('meta', $keys);
        $this->assertContains('google', $keys);
        $this->assertContains('tiktok', $keys);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 2. Editor (no sales_channels.view) gets 403
    // ─────────────────────────────────────────────────────────────────────────

    public function test_editor_cannot_view_sales_channels(): void
    {
        Sanctum::actingAs($this->editor);

        $this->getJson('/api/sales-channels')->assertForbidden();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 3. Credentials are stored encrypted; show returns masked values only
    // ─────────────────────────────────────────────────────────────────────────

    public function test_credentials_are_encrypted_and_masked(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->admin);

        $this->putJson('/api/sales-channels/meta/credentials', [
            'app_id'     => 'my-app-id-123',
            'app_secret' => 'super-secret-value',
        ])->assertOk();

        // Show endpoint returns masked credentials — not raw secrets
        $response = $this->getJson('/api/sales-channels/meta');
        $response->assertOk();

        $credentials = $response->json('data.credentials');
        $this->assertTrue($credentials['has_app_credentials']);

        // Raw secret must NOT appear anywhere in the response
        $encoded = json_encode($credentials);
        $this->assertStringNotContainsString('super-secret-value', (string) $encoded);
        $this->assertStringNotContainsString('my-app-id-123', (string) $encoded);

        // DB row must store encrypted values, not plaintext
        $connection = SalesChannelConnection::query()
            ->whereHas('provider', fn ($q) => $q->where('key', 'meta'))
            ->firstOrFail();

        $rawRow = DB::table('sales_channel_credentials')
            ->where('connection_id', $connection->id)
            ->first();

        $this->assertNotNull($rawRow, 'Credential row should exist in DB');
        $this->assertStringNotContainsString('super-secret-value', (string) ($rawRow->app_secret ?? ''));
        $this->assertStringNotContainsString('my-app-id-123', (string) ($rawRow->app_id ?? ''));

        // The raw columns should be non-empty (Eloquent encryption prefix present)
        $this->assertNotEmpty($rawRow->app_secret);
        $this->assertNotEmpty($rawRow->app_id);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 4. OAuth callback with a bogus state redirects with status=error
    // ─────────────────────────────────────────────────────────────────────────

    public function test_oauth_state_reject(): void
    {
        $response = $this->get(
            '/api/v1/admin/sales-channels/oauth/meta/callback?state=bogus&code=x'
        );

        $response->assertRedirect();

        $location = $response->headers->get('Location') ?? '';
        $this->assertStringContainsString('status=error', $location);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 5. SyncChannelProductJob calls Meta Graph API and updates sync_status
    // ─────────────────────────────────────────────────────────────────────────

    public function test_product_mapper_sync_with_http_fake(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['id' => 'ext-product-123'], 200),
        ]);

        // Resolve the connected meta connection
        $connection = SalesChannelConnection::query()
            ->whereHas('provider', fn ($q) => $q->where('key', 'meta'))
            ->firstOrFail();

        $connection->update(['status' => SalesChannelConnectionStatus::Connected]);

        SalesChannelCredential::query()->updateOrCreate(
            ['connection_id' => $connection->id],
            [
                'app_id'       => 'test-app-id',
                'app_secret'   => 'test-app-secret',
                'access_token' => 'fake-access-token',
            ]
        );

        SalesChannelAsset::query()->create([
            'connection_id' => $connection->id,
            'type'          => 'catalog',
            'external_id'   => 'catalog-999',
            'name'          => 'Test Catalog',
            'is_selected'   => true,
        ]);

        // Create a minimal product + variant
        $product = Product::query()->create([
            'name'   => 'Test Widget',
            'status' => ProductStatus::Active,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id'    => $product->id,
            'title'         => 'Default',
            'sku'           => 'WIDGET-001',
            'selling_price' => 199,
            'cost_price'    => 80,
            'is_default'    => true,
            'status'        => VariantStatus::Active,
        ]);

        // Create the product link (pending sync)
        $link = SalesChannelProductLink::query()->create([
            'connection_id'      => $connection->id,
            'product_id'         => $product->id,
            'product_variant_id' => $variant->id,
            'is_published'       => true,
            'sync_status'        => 'pending',
        ]);

        // Run the job synchronously (bypasses Queue::fake if used)
        $manager = app(ChannelManager::class);
        (new SyncChannelProductJob($connection->id, $product->id, $variant->id))->handle($manager);

        // Assert HTTP was sent to graph.facebook.com
        Http::assertSent(function ($request) {
            return str_contains((string) $request->url(), 'graph.facebook.com');
        });

        // Assert link sync_status updated to synced with the external_id
        $link->refresh();
        $this->assertEquals('synced', $link->sync_status);
        $this->assertEquals('ext-product-123', $link->external_id);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 6. Dispatching the same event_id twice only creates one delivery + one job
    // ─────────────────────────────────────────────────────────────────────────

    public function test_capi_dedupe_same_event_id(): void
    {
        Bus::fake([DeliverChannelEventJob::class]);

        $connection = SalesChannelConnection::query()
            ->whereHas('provider', fn ($q) => $q->where('key', 'meta'))
            ->firstOrFail();

        $connection->update(['status' => SalesChannelConnectionStatus::Connected]);

        SalesChannelCredential::query()->updateOrCreate(
            ['connection_id' => $connection->id],
            [
                'app_id'       => 'test-app-id',
                'app_secret'   => 'test-app-secret',
                'access_token' => 'fake-access-token',
            ]
        );

        // Enable CAPI on the tracking config (created by seeder)
        $connection->trackingConfig()->updateOrCreate(
            ['connection_id' => $connection->id],
            [
                'capi_enabled'  => true,
                'pixel_enabled' => true,
                'pixel_id'      => 'test-pixel-123',
                'event_toggles' => [], // empty = all events enabled
            ]
        );

        $eventId = 'dedupe-event-id-' . uniqid('', true);
        $event   = [
            'event_name'  => 'Purchase',
            'custom_data' => ['currency' => 'EGP', 'value' => 100],
        ];

        $bus = app(CommerceEventBus::class);
        $bus->dispatch($event, $eventId);  // first dispatch → creates delivery + job
        $bus->dispatch($event, $eventId);  // second dispatch → deduped, no new delivery/job

        // Exactly one delivery record
        $this->assertEquals(
            1,
            SalesChannelEventDelivery::query()
                ->where('connection_id', $connection->id)
                ->where('event_id', $eventId)
                ->count(),
            'Expected exactly 1 delivery record after two dispatches with the same event_id.'
        );

        // DeliverChannelEventJob dispatched only once
        Bus::assertDispatchedTimes(DeliverChannelEventJob::class, 1);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 7. Disconnect clears the access token and sets status to disconnected
    // ─────────────────────────────────────────────────────────────────────────

    public function test_disconnect_clears_tokens(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([], 200),
        ]);

        Queue::fake();
        Sanctum::actingAs($this->admin);

        $connection = SalesChannelConnection::query()
            ->whereHas('provider', fn ($q) => $q->where('key', 'meta'))
            ->firstOrFail();

        $connection->update(['status' => SalesChannelConnectionStatus::Connected]);

        SalesChannelCredential::query()->updateOrCreate(
            ['connection_id' => $connection->id],
            [
                'app_id'       => 'test-app-id',
                'app_secret'   => 'test-app-secret',
                'access_token' => 'live-access-token',
            ]
        );

        $this->postJson('/api/sales-channels/meta/disconnect')
            ->assertOk()
            ->assertJsonFragment(['message' => 'Channel disconnected successfully.']);

        // access_token must be nulled out
        $credential = SalesChannelCredential::query()
            ->where('connection_id', $connection->id)
            ->firstOrFail();

        $this->assertNull($credential->access_token);

        // Connection status must be "disconnected"
        $connection->refresh();
        $this->assertEquals(SalesChannelConnectionStatus::Disconnected, $connection->status);
    }

    public function test_resync_updates_existing_meta_catalog_item(): void
    {
        Http::fake(function ($request) {
            if ($request->method() === 'POST' && str_contains($request->url(), '/ext-product-123')) {
                return Http::response(['id' => 'ext-product-123', 'success' => true], 200);
            }

            return Http::response(['data' => []], 200);
        });

        [$connection, $product, $variant, $link] = $this->makeSyncedCatalogLink();
        $link->update(['external_id' => 'ext-product-123', 'sync_status' => 'synced']);

        (new SyncChannelProductJob($connection->id, $product->id, $variant->id))
            ->handle(app(ChannelManager::class));

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && str_contains((string) $request->url(), '/ext-product-123');
        });
        Http::assertNotSent(function ($request) {
            return $request->method() === 'POST'
                && str_contains((string) $request->url(), '/catalog-999/products');
        });

        $link->refresh();
        $this->assertEquals('synced', $link->sync_status);
        $this->assertEquals('ext-product-123', $link->external_id);
    }

    public function test_unpublish_deletes_meta_catalog_item(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['success' => true], 200),
        ]);
        Queue::fake();

        Sanctum::actingAs($this->admin);
        [$connection, $product, $variant, $link] = $this->makeSyncedCatalogLink();
        $link->update(['external_id' => 'ext-product-123', 'sync_status' => 'synced']);

        $this->postJson('/api/sales-channels/meta/products/bulk-exclude', [
            'product_ids' => [$product->id],
        ])->assertOk();

        $link->refresh();
        $this->assertFalse($link->is_published);

        Queue::assertPushed(\App\Jobs\UnpublishChannelProductJob::class);

        (new \App\Jobs\UnpublishChannelProductJob($connection->id, $product->id, $variant->id))
            ->handle(app(ChannelManager::class));

        $link->refresh();
        $this->assertEquals('unpublished', $link->sync_status);
        $this->assertNull($link->external_id);

        Http::assertSent(function ($request) {
            return $request->method() === 'DELETE'
                && str_contains((string) $request->url(), '/ext-product-123');
        });
    }

    public function test_list_assets_follows_graph_pagination(): void
    {
        Http::fake(function ($request) {
            $url = (string) $request->url();

            if (str_contains($url, 'page=2')) {
                return Http::response([
                    'data' => [['id' => 'biz-2', 'name' => 'Second Business']],
                ], 200);
            }

            if (str_contains($url, 'me/businesses')) {
                return Http::response([
                    'data' => [['id' => 'biz-1', 'name' => 'First Business']],
                    'paging' => [
                        'next' => 'https://graph.facebook.com/v21.0/me/businesses?page=2',
                    ],
                ], 200);
            }

            return Http::response(['data' => []], 200);
        });

        Sanctum::actingAs($this->admin);
        [$connection] = $this->makeSyncedCatalogLink();
        $connection->update(['status' => SalesChannelConnectionStatus::Connected]);

        $response = $this->getJson('/api/sales-channels/meta/assets')->assertOk();
        $names = collect($response->json('data'))->where('type', 'business')->pluck('name')->all();

        $this->assertContains('First Business', $names);
        $this->assertContains('Second Business', $names);
    }

    public function test_storefront_product_view_creates_capi_delivery(): void
    {
        Bus::fake([DeliverChannelEventJob::class]);

        [$connection, $product] = $this->makeSyncedCatalogLink();
        $connection->update(['status' => SalesChannelConnectionStatus::Connected]);
        $connection->trackingConfig()->updateOrCreate(
            ['connection_id' => $connection->id],
            [
                'capi_enabled' => true,
                'pixel_enabled' => true,
                'pixel_id' => 'test-pixel-123',
                'event_toggles' => [],
            ],
        );

        $eventId = 'view-event-' . uniqid('', true);
        $visitor = (string) \Illuminate\Support\Str::uuid();
        $session = (string) \Illuminate\Support\Str::uuid();

        $this->postJson('/api/v1/storefront/analytics/events', [
            'events' => [[
                'visitor_id' => $visitor,
                'session_id' => $session,
                'event' => 'product_view',
                'product_id' => $product->id,
                'path' => '/products/widget',
                'meta' => [
                    'event_id' => $eventId,
                    'fbp' => 'fb.1.123',
                ],
            ]],
        ])->assertStatus(202);

        $this->assertDatabaseHas('sales_channel_event_deliveries', [
            'connection_id' => $connection->id,
            'event_id' => $eventId,
            'event_name' => 'ViewContent',
            'channel' => 'server',
        ]);

        Bus::assertDispatched(DeliverChannelEventJob::class);
    }

    public function test_expiring_meta_tokens_are_queued_for_refresh(): void
    {
        Queue::fake();

        [$connection] = $this->makeSyncedCatalogLink();
        $connection->update([
            'status' => SalesChannelConnectionStatus::Connected,
            'token_expires_at' => now()->addDays(2),
        ]);

        (new RefreshExpiringChannelTokensJob)->handle();

        Queue::assertPushed(RefreshChannelTokenJob::class);
    }

    /**
     * @return array{0: SalesChannelConnection, 1: Product, 2: ProductVariant, 3: SalesChannelProductLink}
     */
    private function makeSyncedCatalogLink(): array
    {
        $connection = SalesChannelConnection::query()
            ->whereHas('provider', fn ($q) => $q->where('key', 'meta'))
            ->firstOrFail();

        $connection->update(['status' => SalesChannelConnectionStatus::Connected]);

        SalesChannelCredential::query()->updateOrCreate(
            ['connection_id' => $connection->id],
            [
                'app_id' => 'test-app-id',
                'app_secret' => 'test-app-secret',
                'access_token' => 'fake-access-token',
            ],
        );

        SalesChannelAsset::query()->updateOrCreate(
            [
                'connection_id' => $connection->id,
                'type' => 'catalog',
                'external_id' => 'catalog-999',
            ],
            [
                'name' => 'Test Catalog',
                'is_selected' => true,
            ],
        );

        $product = Product::query()->create([
            'name' => 'Test Widget ' . uniqid(),
            'status' => ProductStatus::Active,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'title' => 'Default',
            'sku' => 'WIDGET-' . uniqid(),
            'selling_price' => 199,
            'cost_price' => 80,
            'is_default' => true,
            'status' => VariantStatus::Active,
        ]);

        $link = SalesChannelProductLink::query()->create([
            'connection_id' => $connection->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'is_published' => true,
            'sync_status' => 'pending',
        ]);

        return [$connection, $product, $variant, $link];
    }
}
