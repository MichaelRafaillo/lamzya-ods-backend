<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CollectionStatus;
use App\Enums\CollectionType;
use App\Enums\DiscountAppliesTo;
use App\Enums\DiscountClass;
use App\Enums\DiscountMethod;
use App\Enums\DiscountType;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\VariantStatus;
use App\Models\Collection;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingRate;
use App\Models\User;
use App\Services\Cart\CartService;
use App\Services\Checkout\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdvancedDiscountsTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private Product $product;

    private ProductVariant $variant;

    private Collection $collection;

    private Inventory $warehouse;

    private ShippingRate $rate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->editor = User::query()->create([
            'name' => 'Discount Editor',
            'username' => 'discount_editor',
            'email' => 'discount_editor@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::Editor,
            'is_active' => true,
        ]);

        $this->product = Product::query()->create([
            'name' => 'Silver Ring',
            'status' => ProductStatus::Active,
        ]);

        $this->variant = ProductVariant::query()->create([
            'product_id' => $this->product->id,
            'title' => 'Default',
            'sku' => 'RING-1',
            'selling_price' => 200,
            'cost_price' => 80,
            'is_default' => true,
            'status' => VariantStatus::Active,
        ]);

        $this->collection = Collection::query()->create([
            'name' => 'Trending',
            'slug' => 'trending',
            'status' => CollectionStatus::Active,
            'type' => CollectionType::Manual,
            'sort_order' => 1,
        ]);
        $this->collection->products()->attach($this->product->id, ['position' => 1]);

        $this->warehouse = Inventory::query()->create([
            'name' => 'Main',
            'code' => 'MAIN',
            'is_active' => true,
            'is_storefront' => true,
        ]);

        InventoryStock::query()->create([
            'inventory_id' => $this->warehouse->id,
            'variant_id' => $this->variant->id,
            'quantity' => 50,
            'reserved_quantity' => 0,
            'available_quantity' => 50,
        ]);

        $this->rate = ShippingRate::query()->create([
            'name' => 'Cairo Delivery',
            'code' => 'CAI',
            'territory_code' => 'EG',
            'shipment_method' => OrderShipmentMethod::InHouse,
            'price' => 40,
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_existing_order_code_still_applies_after_backfill_defaults(): void
    {
        $discount = Discount::query()->create([
            'code' => 'SAVE10',
            'type' => DiscountType::Percentage,
            'value' => 10,
            'is_active' => true,
        ]);

        $this->assertSame(DiscountClass::Order, $discount->fresh()->class);
        $this->assertSame(DiscountMethod::Code, $discount->fresh()->method);

        $cart = $this->seedCart(2);
        $resolved = app(\App\Services\Checkout\DiscountService::class)->resolveForCart($cart, 0.0, 'SAVE10');

        $this->assertSame(40.0, $resolved['merchandise_discount']);
        $this->assertNull($resolved['discount_error']);
    }

    public function test_product_discount_limited_to_selected_collections(): void
    {
        Sanctum::actingAs($this->editor);

        $this->postJson('/api/v1/admin/discounts', [
            'title' => 'Collection 20%',
            'method' => 'code',
            'class' => 'product',
            'code' => 'COL20',
            'type' => 'percentage',
            'value' => 20,
            'applies_to' => 'specific_collections',
            'collection_ids' => [$this->collection->id],
            'is_active' => true,
        ])->assertCreated();

        $otherProduct = Product::query()->create([
            'name' => 'Other',
            'status' => ProductStatus::Active,
        ]);
        $otherVariant = ProductVariant::query()->create([
            'product_id' => $otherProduct->id,
            'title' => 'Default',
            'sku' => 'OTHER-1',
            'selling_price' => 100,
            'cost_price' => 40,
            'is_default' => true,
            'status' => VariantStatus::Active,
        ]);
        InventoryStock::query()->create([
            'inventory_id' => $this->warehouse->id,
            'variant_id' => $otherVariant->id,
            'quantity' => 20,
            'reserved_quantity' => 0,
            'available_quantity' => 20,
        ]);

        $cartService = app(CartService::class);
        $cart = $cartService->resolveCart(null, null, createIfMissing: true);
        $cartService->addItem(null, $cart->token, $otherVariant->id, 1);
        $cart->update(['discount_code' => 'COL20']);
        $presented = $cartService->present($cart->refresh());

        $this->assertNotNull($presented['discount_error']);
        $this->assertSame('0.00', $presented['discount_amount']);

        $cartService->addItem(null, $cart->token, $this->variant->id, 1);
        $presented = $cartService->present($cart->refresh());
        $this->assertNull($presented['discount_error']);
        $this->assertSame('40.00', $presented['discount_amount']);
    }

    public function test_automatic_order_discount_applies_without_code(): void
    {
        Discount::query()->create([
            'title' => 'Auto 15%',
            'method' => DiscountMethod::Automatic,
            'class' => DiscountClass::Order,
            'code' => '__AUTO__TEST123',
            'type' => DiscountType::Percentage,
            'value' => 15,
            'applies_to' => DiscountAppliesTo::All,
            'is_active' => true,
        ]);

        $cart = $this->seedCart(1);
        $presented = app(CartService::class)->present($cart);

        $this->assertSame('30.00', $presented['discount_amount']);
        $this->assertCount(1, $presented['applied_discounts']);
        $this->assertSame('automatic', $presented['applied_discounts'][0]['method']);
    }

    public function test_bxgy_get_line_discount(): void
    {
        Discount::query()->create([
            'title' => 'BOGO',
            'method' => DiscountMethod::Code,
            'class' => DiscountClass::Bxgy,
            'code' => 'BOGO',
            'type' => DiscountType::Percentage,
            'value' => 100,
            'applies_to' => DiscountAppliesTo::All,
            'bxgy_buy_quantity' => 1,
            'bxgy_get_quantity' => 1,
            'bxgy_get_value_type' => DiscountType::Percentage,
            'bxgy_get_value' => 100,
            'is_active' => true,
        ]);

        $cart = $this->seedCart(2);
        $cart->update(['discount_code' => 'BOGO']);
        $presented = app(CartService::class)->present($cart);

        $this->assertSame('200.00', $presented['discount_amount']);
    }

    public function test_free_shipping_discount_zeros_shipping_when_eligible(): void
    {
        Discount::query()->create([
            'title' => 'Free ship',
            'method' => DiscountMethod::Automatic,
            'class' => DiscountClass::Shipping,
            'code' => '__AUTO__SHIP1',
            'type' => DiscountType::Percentage,
            'value' => 100,
            'applies_to' => DiscountAppliesTo::All,
            'is_active' => true,
            'combines_with_product' => true,
            'combines_with_order' => true,
        ]);

        $cart = $this->seedCart(1);
        $summary = app(CheckoutService::class)->summarize(
            null,
            $cart->token,
            [
                'address1' => '1 Test St',
                'city' => 'Cairo',
                'territory_code' => 'EG',
                'country' => 'Egypt',
            ],
            $this->rate->id,
        );

        $this->assertSame('0.00', $summary['totals']['shipping']);
        $this->assertSame('40.00', $summary['totals']['shipping_discount']);
    }

    public function test_product_code_combines_with_automatic_shipping_when_flags_allow(): void
    {
        Discount::query()->create([
            'title' => '10% products',
            'method' => DiscountMethod::Code,
            'class' => DiscountClass::Product,
            'code' => 'P10',
            'type' => DiscountType::Percentage,
            'value' => 10,
            'applies_to' => DiscountAppliesTo::All,
            'combines_with_shipping' => true,
            'is_active' => true,
        ]);

        Discount::query()->create([
            'title' => 'Free ship',
            'method' => DiscountMethod::Automatic,
            'class' => DiscountClass::Shipping,
            'code' => '__AUTO__SHIP2',
            'type' => DiscountType::Percentage,
            'value' => 100,
            'applies_to' => DiscountAppliesTo::All,
            'combines_with_product' => true,
            'is_active' => true,
        ]);

        $cart = $this->seedCart(1);
        $cart->update(['discount_code' => 'P10']);

        $summary = app(CheckoutService::class)->summarize(
            null,
            $cart->token,
            [
                'address1' => '1 Test St',
                'city' => 'Cairo',
                'territory_code' => 'EG',
                'country' => 'Egypt',
            ],
            $this->rate->id,
        );

        $this->assertSame('20.00', $summary['totals']['discount_amount']);
        $this->assertSame('40.00', $summary['totals']['shipping_discount']);
        $this->assertCount(2, $summary['totals']['applied_discounts']);
    }

    public function test_admin_can_create_automatic_discount(): void
    {
        Sanctum::actingAs($this->editor);

        $response = $this->postJson('/api/v1/admin/discounts', [
            'title' => 'Weekend auto',
            'method' => 'automatic',
            'class' => 'order',
            'type' => 'fixed_amount',
            'value' => 25,
            'applies_to' => 'all',
            'is_active' => true,
        ])->assertCreated();

        $this->assertNull($response->json('data.code'));
        $this->assertSame('automatic', $response->json('data.method'));
        $this->assertDatabaseHas('discounts', [
            'title' => 'Weekend auto',
            'method' => 'automatic',
            'class' => 'order',
        ]);
    }

    private function seedCart(int $qty): \App\Models\Cart
    {
        $cartService = app(CartService::class);
        $cart = $cartService->resolveCart(null, null, createIfMissing: true);
        $cartService->addItem(null, $cart->token, $this->variant->id, $qty);

        return $cart->refresh()->load('items');
    }
}
