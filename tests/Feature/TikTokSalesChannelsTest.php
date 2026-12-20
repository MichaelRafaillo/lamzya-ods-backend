<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Enums\SalesChannelConnectionStatus;
use App\Enums\UserRole;
use App\Enums\VariantStatus;
use App\Jobs\SyncChannelProductJob;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\SalesChannelAsset;
use App\Models\SalesChannelConnection;
use App\Models\SalesChannelCredential;
use App\Services\SalesChannels\ChannelManager;
use Database\Seeders\SalesChannelProviderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TikTokSalesChannelsTest extends TestCase
{
    use RefreshDatabase;

    private \App\Models\User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SalesChannelProviderSeeder::class);

        $this->admin = \App\Models\User::query()->create([
            'name' => 'TikTok Admin',
            'username' => 'tiktok_admin',
            'email' => 'tiktok_admin@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);
        $this->admin->syncRoles(['administrator']);
    }

    public function test_tiktok_channel_is_live_in_provider_list(): void
    {
        Sanctum::actingAs($this->admin);

        $tiktok = collect($this->getJson('/api/sales-channels')->json('data'))
            ->firstWhere('key', 'tiktok');

        $this->assertNotNull($tiktok);
        $this->assertTrue((bool) ($tiktok['capabilities']['oauth'] ?? false));
        $this->assertTrue((bool) ($tiktok['capabilities']['catalog_sync'] ?? false));
        $this->assertTrue((bool) ($tiktok['capabilities']['pixel'] ?? false));
        $this->assertTrue((bool) ($tiktok['capabilities']['server_events'] ?? false));
    }

    public function test_tiktok_oauth_start_returns_tiktok_authorize_url(): void
    {
        Sanctum::actingAs($this->admin);
        $this->connectTikTokAccount();

        $response = $this->postJson('/api/sales-channels/tiktok/oauth/start')->assertOk();
        $url = (string) $response->json('data.oauth_url');

        $this->assertStringContainsString('business-api.tiktok.com/portal/auth', $url);
        $this->assertStringContainsString('app_id=tiktok-app-id', $url);
    }

    public function test_tiktok_oauth_callback_accepts_auth_code(): void
    {
        Http::fake([
            'https://business-api.tiktok.com/open_api/v1.3/oauth2/access_token/' => Http::response([
                'code' => 0,
                'message' => 'OK',
                'data' => [
                    'access_token' => 'tiktok-access',
                    'advertiser_ids' => ['111'],
                    'scope' => [4],
                ],
            ], 200),
        ]);

        $this->connectTikTokAccount(withToken: false);

        $state = \App\Services\SalesChannels\OAuth\OAuthStateStore::create('tiktok', $this->admin->id);

        $this->get('/api/v1/admin/sales-channels/oauth/tiktok/callback?state=' . $state . '&auth_code=auth-code')
            ->assertRedirect();

        $connection = $this->tiktokConnection();
        $connection->refresh()->load('credentials');

        $this->assertEquals(SalesChannelConnectionStatus::Connected, $connection->status);
        $this->assertSame('tiktok-access', $connection->credentials?->access_token);
        $this->assertNull($connection->token_expires_at);
    }

    public function test_tiktok_lists_business_catalog_advertiser_and_pixel(): void
    {
        Http::fake(function ($request) {
            $url = (string) $request->url();

            if (str_contains($url, '/bc/get/')) {
                return Http::response([
                    'code' => 0,
                    'data' => [
                        'list' => [
                            [
                                'bc_info' => [
                                    'bc_id' => 'bc-1',
                                    'name' => 'Lamzya BC',
                                ],
                            ],
                        ],
                        'page_info' => ['total_page' => 1],
                    ],
                ], 200);
            }

            if (str_contains($url, '/catalog/get/')) {
                return Http::response([
                    'code' => 0,
                    'data' => [
                        'list' => [
                            [
                                'catalog_id' => 'cat-1',
                                'catalog_name' => 'Jewelry Catalog',
                                'catalog_type' => 'ECOM',
                                'bc_info' => ['bc_id' => 'bc-1'],
                            ],
                        ],
                        'page_info' => ['total_page' => 1],
                    ],
                ], 200);
            }

            if (str_contains($url, '/oauth2/advertiser/get/')) {
                return Http::response([
                    'code' => 0,
                    'data' => [
                        'list' => [
                            [
                                'advertiser_id' => '111',
                                'advertiser_name' => 'Lamzya Ads',
                            ],
                        ],
                    ],
                ], 200);
            }

            if (str_contains($url, '/pixel/list/')) {
                return Http::response([
                    'code' => 0,
                    'data' => [
                        'pixels' => [
                            [
                                'pixel_id' => 'px-1',
                                'pixel_code' => 'TTPIXELCODE',
                                'pixel_name' => 'Store Pixel',
                            ],
                        ],
                        'page_info' => ['total_page' => 1],
                    ],
                ], 200);
            }

            return Http::response(['code' => 0, 'data' => ['list' => []]], 200);
        });

        Sanctum::actingAs($this->admin);
        $this->connectTikTokAccount();

        $response = $this->getJson('/api/sales-channels/tiktok/assets')->assertOk();
        $assets = collect($response->json('data'));

        $this->assertSame('bc-1', $assets->firstWhere('type', 'business')['external_id'] ?? null);
        $this->assertSame('cat-1', $assets->firstWhere('type', 'catalog')['external_id'] ?? null);
        $this->assertSame('111', $assets->firstWhere('type', 'ad_account')['external_id'] ?? null);
        $this->assertSame('TTPIXELCODE', $assets->firstWhere('type', 'pixel')['external_id'] ?? null);
    }

    public function test_tiktok_product_sync_uploads_catalog_item(): void
    {
        Http::fake([
            'https://business-api.tiktok.com/open_api/v1.3/catalog/product/upload/' => Http::response([
                'code' => 0,
                'message' => 'OK',
                'data' => ['feed_log_id' => 'log-1'],
            ], 200),
        ]);

        [$connection, $product, $variant] = $this->makeTikTokCatalogLink();

        (new SyncChannelProductJob($connection->id, $product->id, $variant->id))
            ->handle(app(ChannelManager::class));

        Http::assertSent(function ($request) {
            $payload = $request->data();

            return $request->method() === 'POST'
                && str_contains((string) $request->url(), '/catalog/product/upload/')
                && ($payload['bc_id'] ?? null) === 'bc-1'
                && ($payload['catalog_id'] ?? null) === 'cat-1'
                && ($payload['products'][0]['sku_id'] ?? null) === 'TT-SKU-1';
        });

        $this->assertDatabaseHas('sales_channel_product_links', [
            'connection_id' => $connection->id,
            'product_id' => $product->id,
            'sync_status' => 'synced',
            'external_id' => 'TT-SKU-1',
        ]);
    }

    public function test_tiktok_pixel_endpoint_hides_secrets(): void
    {
        $connection = $this->tiktokConnection();
        $connection->update(['status' => SalesChannelConnectionStatus::Connected]);
        $connection->trackingConfig()->updateOrCreate(
            ['connection_id' => $connection->id],
            [
                'pixel_enabled' => true,
                'pixel_id' => 'TTPIXELCODE',
                'capi_enabled' => true,
            ],
        );

        $this->getJson('/api/v1/storefront/sales-channels/tiktok/pixel')
            ->assertOk()
            ->assertJsonPath('data.pixel_id', 'TTPIXELCODE')
            ->assertJsonMissingPath('data.access_token');
    }

    public function test_tiktok_events_api_sends_pixel_track(): void
    {
        Http::fake([
            'https://business-api.tiktok.com/open_api/v1.3/pixel/track/' => Http::response([
                'code' => 0,
                'message' => 'OK',
                'data' => [],
            ], 200),
        ]);

        $connection = $this->connectTikTokAccount();
        $connection->trackingConfig()->update([
            'pixel_id' => 'TTPIXELCODE',
            'capi_enabled' => true,
        ]);

        $result = app(ChannelManager::class)->adapter('tiktok')->pushEvent($connection->fresh(['credentials', 'trackingConfig']), [
            'event_name' => 'Purchase',
            'event_id' => 'evt-1',
            'event_source_url' => 'https://store.test/checkout',
            'custom_data' => [
                'currency' => 'EGP',
                'value' => 120,
                'content_ids' => ['TT-SKU-1'],
            ],
            'user_data' => [
                'client_ip_address' => '127.0.0.1',
                'client_user_agent' => 'PHPUnit',
            ],
        ]);

        $this->assertTrue($result['success']);
        Http::assertSent(function ($request) {
            $payload = $request->data();

            return str_contains((string) $request->url(), '/pixel/track/')
                && ($payload['pixel_code'] ?? null) === 'TTPIXELCODE'
                && ($payload['event'] ?? null) === 'Purchase'
                && ($payload['event_id'] ?? null) === 'evt-1';
        });
    }

    private function tiktokConnection(): SalesChannelConnection
    {
        return SalesChannelConnection::query()
            ->whereHas('provider', fn ($query) => $query->where('key', 'tiktok'))
            ->firstOrFail();
    }

    private function connectTikTokAccount(bool $withToken = true): SalesChannelConnection
    {
        $connection = $this->tiktokConnection();

        SalesChannelCredential::query()->updateOrCreate(
            ['connection_id' => $connection->id],
            [
                'app_id' => 'tiktok-app-id',
                'app_secret' => 'tiktok-app-secret',
                'access_token' => $withToken ? 'tiktok-access' : null,
            ],
        );

        if ($withToken) {
            $connection->update([
                'status' => SalesChannelConnectionStatus::Connected,
            ]);
        }

        return $connection->refresh();
    }

    /**
     * @return array{0: SalesChannelConnection, 1: Product, 2: ProductVariant}
     */
    private function makeTikTokCatalogLink(): array
    {
        $connection = $this->connectTikTokAccount();

        SalesChannelAsset::query()->create([
            'connection_id' => $connection->id,
            'type' => 'business',
            'external_id' => 'bc-1',
            'name' => 'Lamzya BC',
            'is_selected' => true,
        ]);

        SalesChannelAsset::query()->create([
            'connection_id' => $connection->id,
            'type' => 'catalog',
            'external_id' => 'cat-1',
            'name' => 'Jewelry Catalog',
            'is_selected' => true,
            'meta' => ['bc_id' => 'bc-1', 'catalog_type' => 'ECOM'],
        ]);

        $product = Product::query()->create([
            'name' => 'TikTok Ring',
            'status' => ProductStatus::Active,
            'description' => 'A gold ring.',
            'brand' => 'Lamzya',
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'path' => 'https://cdn.example.com/ring.jpg',
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'title' => 'Default',
            'sku' => 'TT-SKU-1',
            'selling_price' => 250,
            'cost_price' => 90,
            'is_default' => true,
            'status' => VariantStatus::Active,
        ]);

        \App\Models\SalesChannelProductLink::query()->create([
            'connection_id' => $connection->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'is_published' => true,
            'sync_status' => 'pending',
        ]);

        return [$connection, $product, $variant];
    }
}
