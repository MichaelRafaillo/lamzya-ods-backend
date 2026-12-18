<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CheckoutEmailStatus;
use App\Enums\CheckoutRecoveryStatus;
use App\Enums\OrderShipmentMethod;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\VariantStatus;
use App\Models\Cart;
use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AbandonedCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

    private ShippingRate $rate;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $product = Product::query()->create([
            'name' => 'Marshmallow Glow',
            'slug' => 'marshmallow-glow',
            'status' => ProductStatus::Active,
        ]);

        $this->variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'MG-30',
            'title' => '30 ml',
            'cost_price' => 100,
            'selling_price' => 570,
            'status' => VariantStatus::Active,
        ]);

        $warehouse = Inventory::query()->create([
            'name' => 'Main SF',
            'code' => 'MAIN-SF-AC',
            'is_active' => true,
            'is_storefront' => true,
        ]);

        InventoryStock::query()->create([
            'inventory_id' => $warehouse->id,
            'variant_id' => $this->variant->id,
            'quantity' => 20,
            'reserved_quantity' => 0,
            'available_quantity' => 20,
        ]);

        $this->rate = ShippingRate::query()->create([
            'name' => 'Cairo/Giza',
            'code' => 'cairo-giza-ac',
            'territory_code' => 'EG',
            'zone_codes' => ['CAI', 'GIZ'],
            'shipment_method' => OrderShipmentMethod::InHouse,
            'price' => 80,
            'free_shipping_threshold' => null,
            'estimated_days_min' => 1,
            'estimated_days_max' => 2,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);
    }

    public function test_progress_with_email_creates_abandoned_eligible_cart(): void
    {
        $cartToken = $this->addItemToCart();

        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/checkout/progress', [
                'email' => 'maha@example.com',
                'phone' => '+201015350318',
                'first_name' => 'Maha',
                'last_name' => 'Hany',
                'shipping_address' => [
                    'first_name' => 'Maha',
                    'last_name' => 'Hany',
                    'address1' => 'Zone 6',
                    'city' => 'Cairo',
                    'territory_code' => 'EG',
                    'zone_code' => 'CAI',
                    'phone' => '+201015350318',
                    'postal_code' => '11779',
                ],
                'shipping_rate_id' => $this->rate->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.email', 'maha@example.com')
            ->assertJsonPath('data.recovery_status', CheckoutRecoveryStatus::NotRecovered->value)
            ->assertJsonPath('data.email_status', CheckoutEmailStatus::NotSent->value);

        $cart = Cart::query()->where('token', $cartToken)->firstOrFail();
        $this->assertNotNull($cart->abandoned_at);
        $this->assertSame('Maha', $cart->first_name);
        $this->assertSame('Cairo', $cart->shipping_address['city'] ?? null);
    }

    public function test_progress_without_email_or_phone_is_rejected(): void
    {
        $cartToken = $this->addItemToCart();

        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/checkout/progress', [
                'first_name' => 'No Contact',
                'shipping_address' => [
                    'city' => 'Cairo',
                    'territory_code' => 'EG',
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/abandoned-checkouts')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_admin_list_defaults_to_incomplete_and_hides_recovered(): void
    {
        Queue::fake();

        $cartToken = $this->addItemToCart();

        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/checkout/progress', [
                'email' => 'guest@example.com',
                'first_name' => 'Guest',
                'shipping_address' => [
                    'first_name' => 'Guest',
                    'last_name' => 'User',
                    'address1' => '1 Nile St',
                    'city' => 'Cairo',
                    'territory_code' => 'EG',
                    'zone_code' => 'CAI',
                    'phone' => '+201000000099',
                ],
                'shipping_rate_id' => $this->rate->id,
            ])
            ->assertOk();

        $list = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/abandoned-checkouts')
            ->assertOk();

        $this->assertCount(1, $list->json('data'));
        $checkoutId = (int) $list->json('data.0.id');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/abandoned-checkouts/{$checkoutId}")
            ->assertOk()
            ->assertJsonPath('data.email', 'guest@example.com')
            ->assertJsonPath('data.totals.tax', '0.00')
            ->assertJsonStructure(['data' => ['items', 'totals' => ['subtotal', 'shipping', 'total']]]);

        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/checkout/place-order', [
                'customer' => [
                    'first_name' => 'Guest',
                    'last_name' => 'User',
                    'email' => 'guest@example.com',
                    'phone' => '+201000000099',
                ],
                'shipping_address' => [
                    'first_name' => 'Guest',
                    'last_name' => 'User',
                    'address1' => '1 Nile St',
                    'city' => 'Cairo',
                    'territory_code' => 'EG',
                    'zone_code' => 'CAI',
                    'phone' => '+201000000099',
                ],
                'shipping_rate_id' => $this->rate->id,
                'payment_method' => 'cod',
            ])
            ->assertCreated();

        $cart = Cart::query()->findOrFail($checkoutId);
        $this->assertSame(CheckoutRecoveryStatus::Recovered, $cart->recovery_status);
        $this->assertNotNull($cart->completed_order_id);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/abandoned-checkouts')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_send_recovery_disabled_leaves_email_status_not_sent(): void
    {
        config(['lamzya.abandoned_checkout.recovery_mail_enabled' => false]);

        $cartToken = $this->addItemToCart();

        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/checkout/progress', [
                'email' => 'recover@example.com',
                'phone' => '+201011122233',
            ])
            ->assertOk();

        $cart = Cart::query()->where('token', $cartToken)->firstOrFail();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/admin/abandoned-checkouts/{$cart->id}/send-recovery")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $cart->refresh();
        $this->assertSame(CheckoutEmailStatus::NotSent, $cart->email_status);
        $this->assertNull($cart->recovery_email_sent_at);
    }

    public function test_admin_can_update_note(): void
    {
        $cartToken = $this->addItemToCart();

        $this->withHeader('X-Cart-Token', $cartToken)
            ->postJson('/api/v1/storefront/checkout/progress', [
                'email' => 'note@example.com',
            ])
            ->assertOk();

        $cart = Cart::query()->where('token', $cartToken)->firstOrFail();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/admin/abandoned-checkouts/{$cart->id}/note", [
                'admin_note' => 'Called customer; will retry tomorrow.',
            ])
            ->assertOk()
            ->assertJsonPath('data.admin_note', 'Called customer; will retry tomorrow.');
    }

    private function addItemToCart(): string
    {
        $response = $this->postJson('/api/v1/storefront/cart/items', [
            'variant_id' => $this->variant->id,
            'quantity' => 1,
        ])->assertOk();

        return (string) $response->json('data.token');
    }
}
