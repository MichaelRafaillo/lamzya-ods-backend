<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Enums\SalesChannelConnectionStatus;
use App\Enums\UserRole;
use App\Enums\VariantStatus;
use App\Jobs\SyncChannelProductJob;
use App\Models\Product;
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

class GoogleSalesChannelsTest extends TestCase
{
    use RefreshDatabase;

    private \App\Models\User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SalesChannelProviderSeeder::class);

        $this->admin = \App\Models\User::query()->create([
            'name' => 'Google Admin',
            'username' => 'google_admin',
            'email' => 'google_admin@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);
        $this->admin->syncRoles(['administrator']);
    }

    public function test_google_channel_is_live_in_provider_list(): void
    {
        Sanctum::actingAs($this->admin);

        $google = collect($this->getJson('/api/sales-channels')->json('data'))
            ->firstWhere('key', 'google');

        $this->assertNotNull($google);
        $this->assertTrue((bool) ($google['capabilities']['oauth'] ?? false));
        $this->assertTrue((bool) ($google['capabilities']['catalog_sync'] ?? false));
    }

    public function test_google_oauth_start_returns_google_authorize_url(): void
    {
        Sanctum::actingAs($this->admin);
        $this->connectGoogleAccount();

        $response = $this->postJson('/api/sales-channels/google/oauth/start')->assertOk();
        $url = (string) $response->json('data.oauth_url');

        $this->assertStringContainsString('accounts.google.com/o/oauth2/v2/auth', $url);
        $this->assertStringContainsString('access_type=offline', $url);
    }

    public function test_google_oauth_callback_stores_tokens(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access',
                'refresh_token' => 'google-refresh',
                'expires_in' => 3600,
            ], 200),
        ]);

        $this->connectGoogleAccount(withToken: false);

        $state = \App\Services\SalesChannels\OAuth\OAuthStateStore::create('google', $this->admin->id);

        $this->get('/api/v1/admin/sales-channels/oauth/google/callback?state=' . $state . '&code=auth-code')
            ->assertRedirect();

        $connection = $this->googleConnection();
        $connection->refresh()->load('credentials');

        $this->assertEquals(SalesChannelConnectionStatus::Connected, $connection->status);
        $this->assertSame('google-access', $connection->credentials?->access_token);
        $this->assertSame('google-refresh', $connection->credentials?->refresh_token);
    }

    public function test_google_lists_merchant_accounts(): void
    {
        Http::fake(function ($request) {
            $url = (string) $request->url();

            if (str_contains($url, 'accounts/authinfo')) {
                return Http::response([
                    'accountIdentifiers' => [
                        ['merchantId' => '555'],
                    ],
                ], 200);
            }

            if (str_contains($url, '/accounts/555')) {
                return Http::response(['name' => 'Lamzya Merchant'], 200);
            }

            return Http::response(['resources' => []], 200);
        });

        Sanctum::actingAs($this->admin);
        $this->connectGoogleAccount();

        $response = $this->getJson('/api/sales-channels/google/assets')->assertOk();
        $account = collect($response->json('data'))->firstWhere('type', 'merchant_account');

        $this->assertNotNull($account);
        $this->assertSame('555', $account['external_id']);
        $this->assertSame('Lamzya Merchant', $account['name']);
    }

    public function test_google_product_sync_posts_to_merchant_center(): void
    {
        Http::fake([
            'https://shoppingcontent.googleapis.com/*' => Http::response([
                'id' => 'online:en:EG:G-SKU-1',
            ], 200),
        ]);

        [$connection, $product, $variant] = $this->makeGoogleCatalogLink();

        (new SyncChannelProductJob($connection->id, $product->id, $variant->id))
            ->handle(app(ChannelManager::class));

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && str_contains((string) $request->url(), '/555/products');
        });

        $this->assertDatabaseHas('sales_channel_product_links', [
            'connection_id' => $connection->id,
            'product_id' => $product->id,
            'sync_status' => 'synced',
            'external_id' => 'online:en:EG:G-SKU-1',
        ]);
    }

    public function test_google_tag_endpoint_hides_secrets(): void
    {
        $connection = $this->googleConnection();
        $connection->update(['status' => SalesChannelConnectionStatus::Connected]);
        $connection->trackingConfig()->updateOrCreate(
            ['connection_id' => $connection->id],
            [
                'pixel_enabled' => true,
                'pixel_id' => 'G-TEST123',
                'capi_enabled' => true,
            ],
        );

        $this->getJson('/api/v1/storefront/sales-channels/google/tag')
            ->assertOk()
            ->assertJsonPath('data.measurement_id', 'G-TEST123')
            ->assertJsonMissingPath('data.api_secret');
    }

    private function googleConnection(): SalesChannelConnection
    {
        return SalesChannelConnection::query()
            ->whereHas('provider', fn ($query) => $query->where('key', 'google'))
            ->firstOrFail();
    }

    private function connectGoogleAccount(bool $withToken = true): SalesChannelConnection
    {
        $connection = $this->googleConnection();

        SalesChannelCredential::query()->updateOrCreate(
            ['connection_id' => $connection->id],
            [
                'app_id' => 'google-client-id',
                'app_secret' => 'google-client-secret',
                'access_token' => $withToken ? 'google-access' : null,
                'refresh_token' => $withToken ? 'google-refresh' : null,
            ],
        );

        if ($withToken) {
            $connection->update([
                'status' => SalesChannelConnectionStatus::Connected,
                'token_expires_at' => now()->addHour(),
            ]);
        }

        return $connection->refresh();
    }

    /**
     * @return array{0: SalesChannelConnection, 1: Product, 2: ProductVariant}
     */
    private function makeGoogleCatalogLink(): array
    {
        $connection = $this->connectGoogleAccount();

        SalesChannelAsset::query()->create([
            'connection_id' => $connection->id,
            'type' => 'merchant_account',
            'external_id' => '555',
            'name' => 'Lamzya Merchant',
            'is_selected' => true,
        ]);

        $product = Product::query()->create([
            'name' => 'Google Widget',
            'status' => ProductStatus::Active,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'title' => 'Default',
            'sku' => 'G-SKU-1',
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
