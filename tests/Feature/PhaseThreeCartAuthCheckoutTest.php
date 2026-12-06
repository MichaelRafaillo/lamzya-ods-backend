<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CategoryStatus;
use App\Enums\DiscountType;
use App\Enums\InventoryTransactionType;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Enums\OrderStatus;
use App\Enums\OrderStockState;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\VariantStatus;
use App\Jobs\SendOrderConfirmationJob;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PhaseThreeCartAuthCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Inventory $warehouse;

    private ProductVariant $mugVariant;

    private ProductVariant $plateVariant;

    private ShippingRate $cairoInHouseRate;

    private ShippingRate $nationwideBostaRate;

    protected function setUp(): void
    {
        parent::setUp();

        $category = Category::query()->create([
            'name' => 'Tableware',
            'slug' => 'tableware',
            'status' => CategoryStatus::Active,
        ]);

        $mugProduct = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Ceramic Mug',
            'slug' => 'ceramic-mug',
            'status' => ProductStatus::Active,
        ]);

        $this->mugVariant = ProductVariant::query()->create([
            'product_id' => $mugProduct->id,
            'sku' => 'MUG-001',
            'title' => 'Sand',
            'cost_price' => 80,
            'selling_price' => 200,
            'compare_at_price' => 250,
            'status' => VariantStatus::Active,
        ]);

        $plateProduct = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Stoneware Plate',
            'slug' => 'stoneware-plate',
            'status' => ProductStatus::Active,
        ]);

        $this->plateVariant = ProductVariant::query()->create([
            'product_id' => $plateProduct->id,
            'sku' => 'PLT-001',
            'title' => 'Olive',
            'cost_price' => 120,
            'selling_price' => 300,
            'status' => VariantStatus::Active,
        ]);

        $this->warehouse = Inventory::query()->create([
            'name' => 'Main Storefront Warehouse',
            'code' => 'MAIN-SF',
            'is_active' => true,
            'is_storefront' => true,
        ]);

        InventoryStock::query()->create([
            'inventory_id' => $this->warehouse->id,
            'variant_id' => $this->mugVariant->id,
            'quantity' => 10,
            'reserved_quantity' => 0,
            'available_quantity' => 10,
        ]);

        InventoryStock::query()->create([
            'inventory_id' => $this->warehouse->id,
            'variant_id' => $this->plateVariant->id,
            'quantity' => 5,
            'reserved_quantity' => 0,
            'available_quantity' => 5,
        ]);

        $this->cairoInHouseRate = ShippingRate::query()->create([
            'name' => 'Cairo & Giza Express',
            'code' => 'cairo-express',
            'territory_code' => 'EG',
            'zone_codes' => ['CAI', 'GIZ'],
            'shipment_method' => OrderShipmentMethod::InHouse,
            'price' => 60,
            'free_shipping_threshold' => 1000,
            'estimated_days_min' => 1,
            'estimated_days_max' => 2,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->nationwideBostaRate = ShippingRate::query()->create([
            'name' => 'Nationwide Courier',
            'code' => 'eg-bosta',
            'territory_code' => 'EG',
            'zone_codes' => null,
            'shipment_method' => OrderShipmentMethod::Bosta,
            'price' => 95,
            'free_shipping_threshold' => 1500,
            'estimated_days_min' => 3,
            'estimated_days_max' => 5,
            'sort_order' => 2,
            'is_active' => true,
        ]);
    }

    public function test_sanctum_surface_isolation_blocks_customer_from_admin_and_staff_from_customer_account(): void
    {
        $registerResponse = $this->postJson('/api/v1/storefront/auth/register', [
            'first_name' => 'Nour',
            'last_name' => 'Hassan',
            'email' => 'nour@example.com',
            'phone' => '+201001112233',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ])->assertCreated();

        $customerToken = (string) $registerResponse->json('data.token');
        $this->assertNotEmpty($customerToken);

        // Customer token must receive 403 on admin endpoints (both /api/v1/admin/* and legacy /api/*).
        $this->withToken($customerToken)
            ->getJson('/api/v1/admin/orders')
            ->assertForbidden();

        $this->withToken($customerToken)
            ->getJson('/api/auth/me')
            ->assertForbidden();

        // Customer token works on storefront customer endpoints.
        $this->withToken($customerToken)
            ->getJson('/api/v1/storefront/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'nour@example.com');

        // Staff login issues a staff-scoped token that cannot access storefront customer account endpoints.
        $this->app['auth']->forgetGuards();

        $admin = User::factory()->create([
            'username' => 'opsadmin',
            'password' => 'AdminPass123!',
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);

        $staffLogin = $this->postJson('/api/v1/admin/auth/login', [
            'username' => $admin->username,
            'password' => 'AdminPass123!',
        ])->assertOk();

        $staffToken = (string) $staffLogin->json('data.token');

        $this->withToken($staffToken)
            ->getJson('/api/v1/admin/orders')
            ->assertOk();

        $this->withToken($staffToken)
            ->getJson('/api/v1/storefront/auth/me')
            ->assertForbidden();

        $this->withToken($staffToken)
            ->getJson('/api/v1/storefront/account/orders')
            ->assertForbidden();
    }

    public function test_customer_profile_and_address_book_crud_with_ownership_isolation(): void
    {
        $resA = $this->postJson('/api/v1/storefront/auth/register', [
            'first_name' => 'Salma',
            'last_name' => 'Ali',
            'email' => 'salma@example.com',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ])->assertCreated();
        $tokenA = (string) $resA->json('data.token');

        $resB = $this->postJson('/api/v1/storefront/auth/register', [
            'first_name' => 'Omar',
            'last_name' => 'Sami',
            'email' => 'omar@example.com',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ])->assertCreated();
        $tokenB = (string) $resB->json('data.token');

        $this->withToken($tokenA)
            ->putJson('/api/v1/storefront/account/profile', [
                'first_name' => 'Salma',
                'last_name' => 'Kamel',
                'phone' => '+201223334455',
            ])
            ->assertOk()
            ->assertJsonPath('data.last_name', 'Kamel');

        $addr1 = $this->withToken($tokenA)
            ->postJson('/api/v1/storefront/account/addresses', [
                'first_name' => 'Salma',
                'last_name' => 'Kamel',
                'address1' => '12 Brazil St',
                'city' => 'Zamalek',
                'territory_code' => 'EG',
                'zone_code' => 'CAI',
                'phone_number' => '+201223334455',
            ])
            ->assertCreated();

        $addr1Id = (int) $addr1->json('data.id');
        $this->assertTrue((bool) $addr1->json('data.is_default'));

        // Customer B cannot read, update, or delete Customer A's address.
        $this->app['auth']->forgetGuards();

        $this->withToken($tokenB)
            ->getJson("/api/v1/storefront/account/addresses/{$addr1Id}")
            ->assertNotFound();

        $this->withToken($tokenB)
            ->deleteJson("/api/v1/storefront/account/addresses/{$addr1Id}")
            ->assertNotFound();

        // Adding a second address marked default flips default cleanly.
        $this->app['auth']->forgetGuards();

        $addr2 = $this->withToken($tokenA)
            ->postJson('/api/v1/storefront/account/addresses', [
                'first_name' => 'Salma',
                'last_name' => 'Kamel',
                'address1' => '90th St',
                'city' => 'New Cairo',
                'territory_code' => 'EG',
                'zone_code' => 'CAI',
                'phone_number' => '+201223334455',
                'is_default' => true,
            ])
            ->assertCreated();
        $addr2Id = (int) $addr2->json('data.id');

        $this->assertEquals($addr2Id, Customer::query()->where('email', 'salma@example.com')->value('default_address_id'));

        $this->withToken($tokenA)
            ->deleteJson("/api/v1/storefront/account/addresses/{$addr2Id}")
            ->assertOk();

        $this->assertEquals($addr1Id, Customer::query()->where('email', 'salma@example.com')->value('default_address_id'));
    }

    public function test_guest_cart_operations_coupon_and_automatic_merge_on_login(): void
    {
        Discount::query()->create([
            'code' => 'WELCOME10',
            'type' => DiscountType::Percentage,
            'value' => 10,
            'max_discount_amount' => 50,
            'is_active' => true,
        ]);

        // Create an existing registered customer who already has 2 mugs in their saved cart.
        $reg = $this->postJson('/api/v1/storefront/auth/register', [
            'first_name' => 'Laila',
            'last_name' => 'Adel',
            'email' => 'laila@example.com',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ])->assertCreated();

        $initialToken = (string) $reg->json('data.token');
        $this->withToken($initialToken)
            ->postJson('/api/v1/storefront/cart/items', [
                'variant_id' => $this->mugVariant->id,
                'quantity' => 2,
            ])
            ->assertOk();

        $this->withToken($initialToken)->postJson('/api/v1/storefront/auth/logout')->assertOk();

        // Ensure Laravel test guard resets between authenticated and guest calls.
        $this->app['auth']->forgetGuards();

        // Browse as guest: add 3 mugs + 1 plate and apply coupon WELCOME10.
        $guestAdd1 = $this->postJson('/api/v1/storefront/cart/items', [
            'variant_id' => $this->mugVariant->id,
            'quantity' => 3,
        ])->assertOk();

        $cartToken = (string) $guestAdd1->json('data.token');
        $this->assertNotEmpty($cartToken);
        $this->assertSame($cartToken, $guestAdd1->headers->get('X-Cart-Token'));

        // Stock cap check: requesting 99 plates when only 5 exist fails with 422.
        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/cart/items', [
                'variant_id' => $this->plateVariant->id,
                'quantity' => 99,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);

        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/cart/items', [
                'variant_id' => $this->plateVariant->id,
                'quantity' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('data.subtotal', '900.00');

        // Apply 10% coupon capped at 50 EGP -> 900 * 10% = 90 capped at 50.00!
        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/cart/discount', [
                'code' => 'welcome10',
            ])
            ->assertOk()
            ->assertJsonPath('data.discount_code', 'WELCOME10')
            ->assertJsonPath('data.discount_amount', '50.00')
            ->assertJsonPath('data.total_before_shipping', '850.00');

        // Login sending X-Cart-Token -> merges 3 guest mugs + 2 customer mugs = 5 mugs + 1 plate + WELCOME10!
        $loginRes = $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/auth/login', [
                'email' => 'laila@example.com',
                'password' => 'SecretPass123!',
            ])
            ->assertOk();

        $this->assertSame(6, $loginRes->json('data.cart.items_count'));
        $this->assertSame('1300.00', $loginRes->json('data.cart.subtotal'));
        $this->assertSame('WELCOME10', $loginRes->json('data.cart.discount_code'));
        $this->assertSame('50.00', $loginRes->json('data.cart.discount_amount'));
    }

    public function test_admin_shipping_and_discount_crud_plus_checkout_summary_zone_and_free_shipping_math(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/shipping-rates', [
                'name' => 'Alexandria Express',
                'code' => 'alex-express',
                'territory_code' => 'EG',
                'zone_codes' => ['ALX'],
                'shipment_method' => 'bosta',
                'price' => 75,
                'free_shipping_threshold' => 1200,
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'alex-express');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/discounts', [
                'code' => 'save100',
                'type' => 'fixed_amount',
                'value' => 100,
                'min_subtotal' => 500,
                'usage_limit' => 2,
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'SAVE100');

        $this->app['auth']->forgetGuards();

        // Guest cart with 3 mugs (600 EGP).
        $cartRes = $this->postJson('/api/v1/storefront/cart/items', [
            'variant_id' => $this->mugVariant->id,
            'quantity' => 3,
        ])->assertOk();
        $cartToken = (string) $cartRes->json('data.token');

        // Summary for Cairo (CAI): matches Cairo Express (60 EGP), applies SAVE100 -> 600 - 100 + 60 = 560.00.
        $caiSummary = $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/checkout/summary', [
                'shipping_address' => [
                    'territory_code' => 'EG',
                    'zone_code' => 'CAI',
                    'city' => 'Cairo',
                ],
                'discount_code' => 'SAVE100',
            ])
            ->assertOk();

        $this->assertSame('cairo-express', $caiSummary->json('data.selected_shipping_rate.code'));
        $this->assertSame('60.00', $caiSummary->json('data.totals.shipping'));
        $this->assertSame('100.00', $caiSummary->json('data.totals.discount_amount'));
        $this->assertSame('560.00', $caiSummary->json('data.totals.total'));

        // Summary for Aswan (ASN): no zone-specific rate, falls back to Nationwide Bosta (95 EGP).
        $asnSummary = $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/checkout/summary', [
                'shipping_address' => [
                    'territory_code' => 'EG',
                    'zone_code' => 'ASN',
                    'city' => 'Aswan',
                ],
            ])
            ->assertOk();

        $this->assertSame('eg-bosta', $asnSummary->json('data.selected_shipping_rate.code'));
        $this->assertSame('95.00', $asnSummary->json('data.totals.shipping'));

        // Increase cart above 1,000 EGP -> Cairo Express becomes FREE (0.00)!
        $this->withHeader('X-Cart-Token', $cartToken)
            ->putJson("/api/v1/storefront/cart/items/{$this->mugVariant->id}", [
                'quantity' => 6, // 1,200 EGP
            ])
            ->assertOk();

        $freeSummary = $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/checkout/summary', [
                'shipping_address' => [
                    'territory_code' => 'EG',
                    'zone_code' => 'CAI',
                ],
            ])
            ->assertOk();

        $this->assertTrue((bool) $freeSummary->json('data.selected_shipping_rate.is_free'));
        $this->assertSame('0.00', $freeSummary->json('data.totals.shipping'));
        $this->assertSame('1200.00', $freeSummary->json('data.totals.total'));
    }

    public function test_guest_checkout_receipt_token_and_upgrade_to_registered_customer_links_order(): void
    {
        Queue::fake();

        Discount::query()->create([
            'code' => 'ONCE50',
            'type' => DiscountType::FixedAmount,
            'value' => 50,
            'usage_limit' => 1,
            'is_active' => true,
        ]);

        $cartRes = $this->postJson('/api/v1/storefront/cart/items', [
            'variant_id' => $this->plateVariant->id,
            'quantity' => 2, // 600 EGP
        ])->assertOk();
        $cartToken = (string) $cartRes->json('data.token');

        $placeRes = $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/checkout/place-order', [
                'customer' => [
                    'first_name' => 'Karim',
                    'last_name' => 'Nabil',
                    'email' => 'karim@example.com',
                    'phone' => '+201099887766',
                ],
                'shipping_address' => [
                    'first_name' => 'Karim',
                    'last_name' => 'Nabil',
                    'address1' => '15 Corniche St',
                    'city' => 'Aswan',
                    'territory_code' => 'EG',
                    'zone_code' => 'ASN',
                    'phone' => '+201099887766',
                ],
                'shipping_rate_id' => $this->nationwideBostaRate->id,
                'payment_method' => 'cod',
                'discount_code' => 'ONCE50',
                'note' => 'Call before arrival',
            ])
            ->assertCreated();

        $orderNumber = (int) $placeRes->json('data.number');
        $guestToken = (string) $placeRes->json('data.guest_token');

        $this->assertNotEmpty($guestToken);
        $this->assertSame(OrderPaymentMethod::BostaCod->value, $placeRes->json('data.payment_method'));
        $this->assertSame('645.00', $placeRes->json('data.total_price')); // 600 - 50 + 95

        Queue::assertPushed(SendOrderConfirmationJob::class);

        // Cart was cleared and discount usage limit (1) is now exhausted.
        $this->withHeader('X-Cart-Token', $cartToken)
            ->getJson('/api/v1/storefront/cart')
            ->assertOk()
            ->assertJsonPath('data.items_count', 0);

        $this->assertSame(1, Discount::query()->where('code', 'ONCE50')->value('used_count'));

        // Guest order receipt requires valid ?token=...
        $this->getJson("/api/v1/storefront/orders/{$orderNumber}")
            ->assertForbidden();

        $this->getJson("/api/v1/storefront/orders/{$orderNumber}?token=wrong-token")
            ->assertForbidden();

        $this->getJson("/api/v1/storefront/orders/{$orderNumber}?token={$guestToken}")
            ->assertOk()
            ->assertJsonPath('data.number', $orderNumber)
            ->assertJsonMissingPath('data.guest_token');

        // When Karim registers with the same email later, his passwordless guest record upgrades in place
        // and his past guest order appears automatically in /account/orders!
        $regRes = $this->postJson('/api/v1/storefront/auth/register', [
            'first_name' => 'Karim',
            'last_name' => 'Nabil',
            'email' => 'karim@example.com',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ])->assertCreated();

        $karimToken = (string) $regRes->json('data.token');

        $this->withToken($karimToken)
            ->getJson('/api/v1/storefront/account/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.number', $orderNumber);
    }

    public function test_checkout_requires_one_storefront_warehouse_to_cover_every_item(): void
    {
        $overflow = Inventory::query()->create([
            'name' => 'Overflow Storefront',
            'code' => 'OVF-SF',
            'is_active' => true,
            'is_storefront' => true,
        ]);

        // Main warehouse keeps mugs but has no plates; overflow holds plates only.
        InventoryStock::query()
            ->where('inventory_id', $this->warehouse->id)
            ->where('variant_id', $this->plateVariant->id)
            ->update(['quantity' => 0, 'available_quantity' => 0]);

        InventoryStock::query()->create([
            'inventory_id' => $overflow->id,
            'variant_id' => $this->plateVariant->id,
            'quantity' => 5,
            'reserved_quantity' => 0,
            'available_quantity' => 5,
        ]);

        // The cart-level stock check sums across warehouses, so both lines are shown as available.
        $cartToken = (string) $this->postJson('/api/v1/storefront/cart/items', [
            'variant_id' => $this->mugVariant->id,
            'quantity' => 2,
        ])->assertOk()->json('data.token');

        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/cart/items', [
                'variant_id' => $this->plateVariant->id,
                'quantity' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('data.all_items_in_stock', true);

        // The checkout preview reports why the order cannot be placed.
        $summary = $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/checkout/summary', [
                'shipping_address' => ['territory_code' => 'EG', 'zone_code' => 'CAI'],
                'shipping_rate_id' => $this->cairoInHouseRate->id,
            ])
            ->assertOk();

        $this->assertFalse((bool) $summary->json('data.ready_to_place_order'));
        $this->assertStringContainsString('No single storefront warehouse', (string) $summary->json('data.stock_issue'));
        $this->assertStringContainsString('PLT-001', (string) $summary->json('data.stock_issue'));

        // Placing the order fails with a clear validation error and leaves no trace behind.
        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/checkout/place-order', [
                'customer' => [
                    'first_name' => 'Split',
                    'last_name' => 'Stock',
                    'email' => 'split@example.com',
                    'phone' => '+201000000001',
                ],
                'shipping_address' => [
                    'first_name' => 'Split',
                    'last_name' => 'Stock',
                    'address1' => '1 Warehouse Rd',
                    'city' => 'Cairo',
                    'territory_code' => 'EG',
                    'zone_code' => 'CAI',
                    'phone' => '+201000000001',
                ],
                'shipping_rate_id' => $this->cairoInHouseRate->id,
                'payment_method' => 'cod',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['stock']);

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, InventoryStock::query()->where('inventory_id', $overflow->id)->value('reserved_quantity'));
        $this->assertSame(0, InventoryStock::query()->where('inventory_id', $this->warehouse->id)->where('variant_id', $this->mugVariant->id)->value('reserved_quantity'));
    }

    public function test_full_stock_lifecycle_reserve_commit_sale_return_and_pre_fulfillment_release(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);
        $driver = User::factory()->create([
            'role' => UserRole::Driver,
            'is_active' => true,
        ]);

        $reg = $this->postJson('/api/v1/storefront/auth/register', [
            'first_name' => 'Hana',
            'last_name' => 'Zaki',
            'email' => 'hana@example.com',
            'phone' => '+201112223344',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ])->assertCreated();
        $customerToken = (string) $reg->json('data.token');

        // --- FLOW A: PlaceOrder (Reserve) -> Confirmed -> Packaged -> Fulfilled (Sale) -> CancelledInDelivery (Return) ---
        $this->withToken($customerToken)
            ->postJson('/api/v1/storefront/cart/items', [
                'variant_id' => $this->mugVariant->id,
                'quantity' => 4, // Initial stock: quantity=10, reserved=0, available=10
            ])
            ->assertOk();

        $orderARes = $this->withToken($customerToken)
            ->postJson('/api/v1/storefront/checkout/place-order', [
                'save_address' => true,
                'shipping_address' => [
                    'first_name' => 'Hana',
                    'last_name' => 'Zaki',
                    'address1' => '8 Road 9',
                    'city' => 'Maadi',
                    'territory_code' => 'EG',
                    'zone_code' => 'CAI',
                    'phone' => '+201112223344',
                ],
                'shipping_rate_id' => $this->cairoInHouseRate->id,
                'payment_method' => 'instapay',
            ])
            ->assertCreated();

        $orderA = Order::query()->where('number', (int) $orderARes->json('data.number'))->firstOrFail();
        $this->assertSame(OrderStockState::Reserved, $orderA->stock_state);
        $this->assertSame(OrderPaymentMethod::Instapay, $orderA->payment_method);

        $stock = InventoryStock::query()
            ->where('inventory_id', $this->warehouse->id)
            ->where('variant_id', $this->mugVariant->id)
            ->firstOrFail();

        // After place-order: on-hand is still 10, reserved is 4, available is 6.
        $this->assertSame(10, $stock->quantity);
        $this->assertSame(4, $stock->reserved_quantity);
        $this->assertSame(6, $stock->available_quantity);

        // Confirm -> Package -> Fulfill as Admin
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/orders/{$orderA->id}/status", [
                'status' => OrderStatus::Confirmed->value,
                'delivery_date' => now()->addDay()->format('Y-m-d'),
                'shipment_method' => OrderShipmentMethod::InHouse->value,
                'driver_user_id' => $driver->id,
            ])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/orders/{$orderA->id}/status", [
                'status' => OrderStatus::Packaged->value,
            ])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/orders/{$orderA->id}/status", [
                'status' => OrderStatus::Fulfilled->value,
                'delivery_date' => now()->addDay()->format('Y-m-d'),
                'shipment_method' => OrderShipmentMethod::InHouse->value,
                'driver_user_id' => $driver->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.stock_state', OrderStockState::Committed->value);

        $stock->refresh();
        // After Fulfilled: on-hand drops from 10 -> 6, reserved drops from 4 -> 0, available remains 6!
        $this->assertSame(6, $stock->quantity);
        $this->assertSame(0, $stock->reserved_quantity);
        $this->assertSame(6, $stock->available_quantity);

        // Transition Fulfilled -> CancelledInDelivery restores on-hand (Return): 6 -> 10!
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/orders/{$orderA->id}/status", [
                'status' => OrderStatus::CancelledInDelivery->value,
                'note' => 'Customer refused delivery at door',
            ])
            ->assertOk()
            ->assertJsonPath('data.stock_state', OrderStockState::Returned->value);

        $stock->refresh();
        $this->assertSame(10, $stock->quantity);
        $this->assertSame(0, $stock->reserved_quantity);
        $this->assertSame(10, $stock->available_quantity);

        // --- FLOW B: PlaceOrder (Reserve) -> CancelledOnConfirmation (Release) ---
        $this->app['auth']->forgetGuards();

        $savedAddressId = (int) Customer::query()->where('email', 'hana@example.com')->value('default_address_id');

        $this->withToken($customerToken)
            ->postJson('/api/v1/storefront/cart/items', [
                'variant_id' => $this->mugVariant->id,
                'quantity' => 3,
            ])
            ->assertOk();

        $orderBRes = $this->withToken($customerToken)
            ->postJson('/api/v1/storefront/checkout/place-order', [
                'address_id' => $savedAddressId,
                'shipping_rate_id' => $this->cairoInHouseRate->id,
                'payment_method' => 'cod',
            ])
            ->assertCreated();

        $orderB = Order::query()->where('number', (int) $orderBRes->json('data.number'))->firstOrFail();

        $stock->refresh();
        $this->assertSame(10, $stock->quantity);
        $this->assertSame(3, $stock->reserved_quantity);
        $this->assertSame(7, $stock->available_quantity);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/orders/{$orderB->id}/status", [
                'status' => OrderStatus::CancelledOnConfirmation->value,
                'note' => 'Customer cancelled by phone',
            ])
            ->assertOk()
            ->assertJsonPath('data.stock_state', OrderStockState::Released->value);

        $stock->refresh();
        $this->assertSame(10, $stock->quantity);
        $this->assertSame(0, $stock->reserved_quantity);
        $this->assertSame(10, $stock->available_quantity);

        // Verify complete audit trail of InventoryTransactions (Reserve, Sale, Return, Reserve, Release).
        $txTypes = InventoryTransaction::query()
            ->where('inventory_id', $this->warehouse->id)
            ->where('variant_id', $this->mugVariant->id)
            ->orderBy('id')
            ->pluck('type')
            ->map(fn (InventoryTransactionType $t) => $t->value)
            ->all();

        $this->assertSame([
            InventoryTransactionType::Reserve->value,
            InventoryTransactionType::Sale->value,
            InventoryTransactionType::Return->value,
            InventoryTransactionType::Reserve->value,
            InventoryTransactionType::Release->value,
        ], $txTypes);
    }
}
