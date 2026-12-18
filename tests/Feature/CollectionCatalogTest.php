<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CollectionType;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\VariantStatus;
use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CollectionCatalogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::query()->create([
            'name' => 'Collection Admin',
            'username' => 'collection_admin',
            'email' => 'collection_admin@lamzya-ods.test',
            'password' => bcrypt('password'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);
    }

    public function test_product_can_belong_to_many_manual_collections(): void
    {
        Sanctum::actingAs($this->admin);

        $home = $this->postJson('/api/v1/admin/collections', [
            'name' => 'Home',
            'type' => 'manual',
        ])->assertCreated()->json('data');

        $gifts = $this->postJson('/api/v1/admin/collections', [
            'name' => 'Gifts',
            'type' => 'manual',
        ])->assertCreated()->json('data');

        $product = $this->postJson('/api/v1/admin/products', [
            'name' => 'Silver Bowl',
            'status' => 'active',
            'collection_ids' => [$home['id'], $gifts['id']],
            'variants' => [[
                'sku' => 'BOWL-1',
                'selling_price' => 400,
                'is_default' => true,
                'status' => 'active',
            ]],
        ])->assertCreated()->json('data');

        $this->assertEqualsCanonicalizing(
            [$home['id'], $gifts['id']],
            $product['collection_ids'],
        );

        $this->getJson('/api/v1/storefront/products?collection=home')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'silver-bowl');

        $this->getJson('/api/v1/storefront/products?collection=gifts')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'silver-bowl');
    }

    public function test_automated_collection_matches_title_and_price_rules(): void
    {
        Sanctum::actingAs($this->admin);

        $cheap = Product::query()->create([
            'name' => 'Tea Light',
            'slug' => 'tea-light',
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::query()->create([
            'product_id' => $cheap->id,
            'sku' => 'TEA-1',
            'title' => 'Default',
            'selling_price' => 50,
            'is_default' => true,
            'status' => VariantStatus::Active,
        ]);

        $premium = Product::query()->create([
            'name' => 'Tea Ceremony Set',
            'slug' => 'tea-ceremony-set',
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::query()->create([
            'product_id' => $premium->id,
            'sku' => 'TEA-SET',
            'title' => 'Default',
            'selling_price' => 900,
            'is_default' => true,
            'status' => VariantStatus::Active,
        ]);

        $collection = $this->postJson('/api/v1/admin/collections', [
            'name' => 'Tea under 100',
            'type' => 'automated',
            'match' => 'all',
            'rules' => [
                ['column' => 'product_title', 'operator' => 'contains', 'value' => 'Tea'],
                ['column' => 'product_price', 'operator' => 'less_than', 'value' => '100'],
            ],
        ])->assertCreated()->json('data');

        $this->assertSame(CollectionType::Automated->value, $collection['type']);
        $this->assertCount(1, $collection['products']);
        $this->assertSame('Tea Light', $collection['products'][0]['name']);

        $this->getJson('/api/v1/storefront/products?collection=tea-under-100')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'tea-light');
    }

    public function test_product_update_recomputes_automated_membership(): void
    {
        Sanctum::actingAs($this->admin);

        $product = $this->postJson('/api/v1/admin/products', [
            'name' => 'Linen Napkin',
            'status' => 'active',
            'variants' => [[
                'sku' => 'NAP-1',
                'selling_price' => 80,
                'is_default' => true,
                'status' => 'active',
            ]],
        ])->assertCreated()->json('data');

        $collection = $this->postJson('/api/v1/admin/collections', [
            'name' => 'Linen',
            'type' => 'automated',
            'match' => 'all',
            'rules' => [
                ['column' => 'product_title', 'operator' => 'contains', 'value' => 'Linen'],
            ],
        ])->assertCreated()->json('data');

        $this->assertCount(1, $collection['products']);

        $this->putJson('/api/v1/admin/products/'.$product['id'], [
            'name' => 'Cotton Napkin',
            'variants' => [[
                'id' => $product['variants'][0]['id'],
                'sku' => 'NAP-1',
                'selling_price' => 80,
                'is_default' => true,
                'status' => 'active',
            ]],
        ])->assertOk();

        $this->getJson('/api/v1/admin/collections/'.$collection['id'])
            ->assertOk()
            ->assertJsonCount(0, 'data.products');
    }

    public function test_cover_fields_round_trip(): void
    {
        Sanctum::actingAs($this->admin);

        $created = $this->postJson('/api/v1/admin/collections', [
            'name' => 'New Arrivals',
            'subtitle' => 'Quiet pieces for the table',
            'description' => 'Seasonal silverware.',
            'type' => 'manual',
        ])->assertCreated()->json('data');

        $this->assertSame('Quiet pieces for the table', $created['subtitle']);

        $this->getJson('/api/v1/storefront/collections/new-arrivals')
            ->assertOk()
            ->assertJsonPath('data.subtitle', 'Quiet pieces for the table')
            ->assertJsonPath('data.description', 'Seasonal silverware.');
    }
}
