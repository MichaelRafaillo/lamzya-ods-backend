<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Inventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseTwoStorefrontCatalogCmsTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->editor = User::query()->create([
            'name' => 'Catalog Manager',
            'username' => 'catalog_mgr',
            'email' => 'catalog_mgr@lamzya-ods.test',
            'password' => bcrypt('password'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);
    }

    public function test_storefront_catalog_exposes_safe_seo_payloads_and_hides_drafts_and_cost_prices(): void
    {
        Sanctum::actingAs($this->editor);

        $activeCollection = $this->postJson('/api/v1/admin/collections', [
            'name' => 'Luxury Candles',
            'meta_title' => 'Buy Luxury Candles | Lamzya',
            'meta_description' => 'Hand-poured scented candles.',
            'status' => 'active',
            'type' => 'manual',
        ])->assertCreated()->json('data');

        $draftCollection = $this->postJson('/api/v1/admin/collections', [
            'name' => 'PrivateArchive',
            'status' => 'inactive',
            'type' => 'manual',
        ])->assertCreated()->json('data');

        $activeProduct = $this->postJson('/api/v1/admin/products', [
            'collection_ids' => [$activeCollection['id']],
            'name' => 'Amber Oud Candle',
            'description' => 'Warm amber and oud notes.',
            'status' => 'active',
            'meta_title' => 'Amber Oud Candle - Lamzya',
            'meta_description' => 'Shop Amber Oud scented candle.',
            'variants' => [
                [
                    'sku' => 'AMB-OUD-250',
                    'selling_price' => 650,
                    'compare_at_price' => 800,
                    'cost_price' => 210,
                    'is_default' => true,
                    'status' => 'active',
                ],
            ],
        ])->assertCreated()->json('data');

        $this->assertSame('amber-oud-candle', $activeProduct['slug']);
        $this->assertNotNull($activeProduct['published_at']);
        $this->assertSame('800.00', $activeProduct['default_variant']['compare_at_price']);

        // Draft product should never appear on storefront
        $this->postJson('/api/v1/admin/products', [
            'collection_ids' => [$activeCollection['id']],
            'name' => 'Secret Prototype Candle',
            'status' => 'draft',
            'variants' => [
                [
                    'sku' => 'SEC-001',
                    'selling_price' => 500,
                    'cost_price' => 150,
                    'is_default' => true,
                    'status' => 'active',
                ],
            ],
        ])->assertCreated();

        // Public Storefront requests (no auth)
        $this->app['auth']->forgetGuards();

        $collectionsRes = $this->getJson('/api/v1/storefront/collections')->assertOk();
        $this->assertCount(1, $collectionsRes->json('data'));
        $collectionsRes->assertJsonPath('data.0.slug', 'luxury-candles')
            ->assertJsonPath('data.0.seo.meta_title', 'Buy Luxury Candles | Lamzya')
            ->assertJsonPath('data.0.products_count', 1);

        $this->getJson('/api/v1/storefront/collections/'.$draftCollection['slug'])->assertNotFound();
        $this->getJson('/api/v1/storefront/products/secret-prototype-candle')->assertNotFound();

        $listRes = $this->getJson('/api/v1/storefront/products?collection=luxury-candles&min_price=600&max_price=700')
            ->assertOk();
        $this->assertCount(1, $listRes->json('data'));
        $listRes->assertJsonPath('data.0.slug', 'amber-oud-candle')
            ->assertJsonPath('data.0.price', '650.00')
            ->assertJsonPath('data.0.compare_at_price', '800.00');
        $this->assertArrayNotHasKey('cost_price', $listRes->json('data.0'));

        $detailRes = $this->getJson('/api/v1/storefront/products/amber-oud-candle')->assertOk();
        $detailRes->assertJsonPath('data.seo.meta_title', 'Amber Oud Candle - Lamzya')
            ->assertJsonPath('data.variants.0.price', '650.00')
            ->assertJsonPath('data.variants.0.compare_at_price', '800.00');

        // Strictly verify cost_price and barcode are absent from storefront variant payload
        $variantPayload = $detailRes->json('data.variants.0');
        $this->assertArrayNotHasKey('cost_price', $variantPayload);
        $this->assertArrayNotHasKey('barcode', $variantPayload);

        $slugs = $this->getJson('/api/v1/storefront/slugs')->assertOk()->json('data');
        $this->assertSame(['amber-oud-candle'], $slugs['products']);
        $this->assertSame(['luxury-candles'], $slugs['collections']);
    }

    public function test_storefront_stock_only_counts_active_storefront_inventories_and_invalidates_cache_and_isr(): void
    {
        Http::fake();
        Config::set('services.storefront.revalidate_url', 'https://lamzya.com/api/revalidate');
        Config::set('services.storefront.revalidate_secret', 'isr-secret-token');
        Config::set('services.storefront.cache_ttl', 600);

        Sanctum::actingAs($this->editor);

        $onlineWarehouse = Inventory::query()->create([
            'name' => 'Main Online Warehouse',
            'code' => 'wh-online',
            'is_active' => true,
            'is_storefront' => true,
        ]);

        $offlineWarehouse = Inventory::query()->create([
            'name' => 'Damaged / Showroom Stock',
            'code' => 'wh-offline',
            'is_active' => true,
            'is_storefront' => false,
        ]);

        $this->postJson('/api/v1/admin/collections', [
            'name' => 'Diffusers',
            'status' => 'active',
            'type' => 'manual',
        ])->assertCreated();

        $product = $this->postJson('/api/v1/admin/products', [
            'name' => 'White Musk Diffuser',
            'status' => 'active',
            'variants' => [
                [
                    'sku' => 'DIFF-MUSK-1',
                    'selling_price' => 950,
                    'cost_price' => 300,
                    'is_default' => true,
                    'status' => 'active',
                ],
            ],
        ])->assertCreated()->json('data');

        $variantId = $product['variants'][0]['id'];

        // Put 25 units in non-storefront warehouse -> storefront must still report 0 / out of stock
        $this->putJson("/api/v1/admin/inventories/{$offlineWarehouse->id}/stock/{$variantId}", [
            'quantity' => 25,
        ])->assertOk();

        // Warm the storefront cache
        $firstDetail = $this->getJson('/api/v1/storefront/products/white-musk-diffuser')->assertOk();
        $firstDetail->assertJsonPath('data.in_stock', false)
            ->assertJsonPath('data.variants.0.available_quantity', 0);

        $this->getJson('/api/v1/storefront/products?in_stock=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        Http::fake(); // reset recorded requests before online stock adjustment

        // Add 7 units to online storefront warehouse -> cache bumps & ISR webhook fires
        $this->postJson("/api/v1/admin/inventories/{$onlineWarehouse->id}/stock/{$variantId}/adjust", [
            'quantity_delta' => 7,
        ])->assertOk();

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'https://lamzya.com/api/revalidate'
                && $request->hasHeader('X-Revalidate-Secret', 'isr-secret-token')
                && in_array('product:white-musk-diffuser', $request['tags'] ?? [], true)
                && in_array('/products/white-musk-diffuser', $request['paths'] ?? [], true);
        });

        // Subsequent storefront read gets fresh cached stock = 7 (not 32!)
        $secondDetail = $this->getJson('/api/v1/storefront/products/white-musk-diffuser')->assertOk();
        $secondDetail->assertJsonPath('data.in_stock', true)
            ->assertJsonPath('data.variants.0.available_quantity', 7);

        // Flip online warehouse is_storefront => false -> storefront immediately drops to 0
        $this->putJson("/api/v1/admin/inventories/{$onlineWarehouse->id}", [
            'is_storefront' => false,
        ])->assertOk()->assertJsonPath('data.is_storefront', false);

        $thirdDetail = $this->getJson('/api/v1/storefront/products/white-musk-diffuser')->assertOk();
        $thirdDetail->assertJsonPath('data.in_stock', false)
            ->assertJsonPath('data.variants.0.available_quantity', 0);
    }

    public function test_cms_pages_and_banners_admin_crud_and_storefront_delivery(): void
    {
        Storage::fake('public');
        Config::set('filesystems.media_disk', 'public');
        Http::fake();
        Config::set('services.storefront.revalidate_url', 'https://lamzya.com/api/revalidate');
        Config::set('services.storefront.revalidate_secret', 'cms-secret');

        Sanctum::actingAs($this->editor);

        // 1. Create a draft CMS page -> hidden on storefront
        $page = $this->postJson('/api/v1/admin/cms-pages', [
            'title' => 'Shipping & Returns',
            'body' => '<p>Fast delivery across Egypt.</p>',
            'blocks' => [
                ['type' => 'rich_text', 'settings' => ['heading' => 'Returns', 'body' => '14 days']],
            ],
            'meta_title' => 'Shipping Policy | Lamzya',
            'status' => 'draft',
        ])->assertCreated()->json('data');

        $this->assertSame('shipping-returns', $page['slug']);
        $this->getJson('/api/v1/storefront/cms/pages/shipping-returns')->assertNotFound();

        // Publish the CMS page -> visible on storefront & triggers ISR
        $this->putJson("/api/v1/admin/cms-pages/{$page['id']}", [
            'status' => 'published',
        ])->assertOk()->assertJsonPath('data.status', 'published');

        $this->getJson('/api/v1/storefront/cms/pages/shipping-returns')
            ->assertOk()
            ->assertJsonPath('data.title', 'Shipping & Returns')
            ->assertJsonPath('data.seo.meta_title', 'Shipping Policy | Lamzya')
            ->assertJsonPath('data.blocks.0.type', 'rich_text');

        // 2. Create active + future-scheduled CMS banners
        $desktopBanner = UploadedFile::fake()->create('hero.webp', 64, 'image/webp');
        $this->post('/api/v1/admin/cms-banners', [
            'title' => 'Winter Oud Collection',
            'subtitle' => 'Up to 20% off',
            'placement' => 'home_hero',
            'image' => $desktopBanner,
            'cta_label' => 'Shop Now',
            'cta_url' => '/collections/luxury-candles',
            'sort_order' => 1,
            'is_active' => '1',
        ], ['Accept' => 'application/json'])->assertCreated();

        $futureBanner = UploadedFile::fake()->create('future.webp', 64, 'image/webp');
        $this->post('/api/v1/admin/cms-banners', [
            'title' => 'Next Month Campaign',
            'placement' => 'home_hero',
            'image' => $futureBanner,
            'sort_order' => 2,
            'is_active' => '1',
            'starts_at' => now()->addDays(5)->toIso8601String(),
        ], ['Accept' => 'application/json'])->assertCreated();

        $banners = $this->getJson('/api/v1/storefront/cms/banners?placement=home_hero')
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $banners);
        $this->assertSame('Winter Oud Collection', $banners[0]['title']);
        $this->assertStringContainsString('/storage/cms/banners/', (string) $banners[0]['image_url']);

        Http::assertSent(fn (HttpClientRequest $req): bool => $req->hasHeader('X-Revalidate-Secret', 'cms-secret'));
    }
}
