<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CategoryStatus;
use App\Enums\InventoryTransactionType;
use App\Enums\InventoryTransferStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\VariantStatus;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryStock;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransfer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryTransactionTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Inventory $warehouseA;

    private Inventory $warehouseB;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::query()->create([
            'name' => 'Inventory Manager',
            'username' => 'inv_mgr',
            'email' => 'inv@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::InventoryUser,
            'is_active' => true,
        ]);

        $this->warehouseA = Inventory::query()->create([
            'name' => 'Main',
            'code' => 'MAIN',
            'address' => null,
            'is_active' => true,
        ]);

        $this->warehouseB = Inventory::query()->create([
            'name' => 'Shop',
            'code' => 'SHOP',
            'address' => null,
            'is_active' => true,
        ]);

        $category = Category::query()->create([
            'name' => 'Apparel',
            'slug' => 'apparel',
            'description' => null,
            'sort_order' => 0,
            'status' => CategoryStatus::Active,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Shirt',
            'description' => null,
            'status' => ProductStatus::Active,
        ]);

        $this->variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'title' => 'Red M',
            'sku' => 'SHIRT-RED-M',
            'barcode' => null,
            'selling_price' => 10,
            'cost_price' => 5,
            'weight' => null,
            'is_default' => true,
            'status' => VariantStatus::Active,
        ]);

        Sanctum::actingAs($this->manager);
    }

    public function test_adjustment_increases_quantity_and_writes_transaction(): void
    {
        $response = $this->postJson(
            "/api/inventories/{$this->warehouseA->id}/stock/{$this->variant->id}/adjust",
            ['quantity_delta' => 10],
        );

        $response->assertOk();

        $this->assertDatabaseHas('inventory_stock', [
            'inventory_id' => $this->warehouseA->id,
            'variant_id' => $this->variant->id,
            'quantity' => 10,
            'available_quantity' => 10,
        ]);

        $this->assertDatabaseHas('inventory_transactions', [
            'inventory_id' => $this->warehouseA->id,
            'variant_id' => $this->variant->id,
            'type' => InventoryTransactionType::Adjustment->value,
            'quantity' => 10,
            'balance_after' => 10,
        ]);
    }

    public function test_cannot_set_on_hand_below_reserved(): void
    {
        InventoryStock::query()->create([
            'inventory_id' => $this->warehouseA->id,
            'variant_id' => $this->variant->id,
            'quantity' => 10,
            'reserved_quantity' => 5,
            'available_quantity' => 5,
        ]);

        $response = $this->putJson(
            "/api/inventories/{$this->warehouseA->id}/stock/{$this->variant->id}",
            ['quantity' => 3],
        );

        $response->assertStatus(422);
    }

    public function test_reserve_updates_available_and_logs_transaction(): void
    {
        InventoryStock::query()->create([
            'inventory_id' => $this->warehouseA->id,
            'variant_id' => $this->variant->id,
            'quantity' => 10,
            'reserved_quantity' => 0,
            'available_quantity' => 10,
        ]);

        $response = $this->postJson(
            "/api/inventories/{$this->warehouseA->id}/stock/{$this->variant->id}/reserve",
            ['reserved_quantity' => 3],
        );

        $response->assertOk();

        $this->assertDatabaseHas('inventory_stock', [
            'inventory_id' => $this->warehouseA->id,
            'variant_id' => $this->variant->id,
            'quantity' => 10,
            'reserved_quantity' => 3,
            'available_quantity' => 7,
        ]);

        $this->assertDatabaseHas('inventory_transactions', [
            'type' => InventoryTransactionType::Reserve->value,
            'quantity' => 3,
            'balance_after' => 7,
        ]);
    }

    public function test_transfer_approve_moves_stock_and_creates_pair_transactions(): void
    {
        InventoryStock::query()->create([
            'inventory_id' => $this->warehouseA->id,
            'variant_id' => $this->variant->id,
            'quantity' => 20,
            'reserved_quantity' => 0,
            'available_quantity' => 20,
        ]);

        InventoryStock::query()->create([
            'inventory_id' => $this->warehouseB->id,
            'variant_id' => $this->variant->id,
            'quantity' => 0,
            'reserved_quantity' => 0,
            'available_quantity' => 0,
        ]);

        $create = $this->postJson('/api/inventory-transfers', [
            'from_inventory_id' => $this->warehouseA->id,
            'to_inventory_id' => $this->warehouseB->id,
            'items' => [
                ['variant_id' => $this->variant->id, 'quantity' => 8],
            ],
        ]);

        $create->assertCreated();
        $transferId = $create->json('data.id');

        $approve = $this->postJson("/api/inventory-transfers/{$transferId}/approve");
        $approve->assertOk();

        $this->assertDatabaseHas('inventory_transfers', [
            'id' => $transferId,
            'status' => InventoryTransferStatus::Approved->value,
        ]);

        $this->assertDatabaseHas('inventory_stock', [
            'inventory_id' => $this->warehouseA->id,
            'variant_id' => $this->variant->id,
            'quantity' => 12,
        ]);

        $this->assertDatabaseHas('inventory_stock', [
            'inventory_id' => $this->warehouseB->id,
            'variant_id' => $this->variant->id,
            'quantity' => 8,
        ]);

        $this->assertEquals(
            2,
            InventoryTransaction::query()->where('reference_id', $transferId)->count(),
        );
    }

    public function test_transfer_approve_fails_when_insufficient_available(): void
    {
        InventoryStock::query()->create([
            'inventory_id' => $this->warehouseA->id,
            'variant_id' => $this->variant->id,
            'quantity' => 5,
            'reserved_quantity' => 4,
            'available_quantity' => 1,
        ]);

        $create = $this->postJson('/api/inventory-transfers', [
            'from_inventory_id' => $this->warehouseA->id,
            'to_inventory_id' => $this->warehouseB->id,
            'items' => [
                ['variant_id' => $this->variant->id, 'quantity' => 3],
            ],
        ]);

        $transferId = $create->json('data.id');

        $approve = $this->postJson("/api/inventory-transfers/{$transferId}/approve");
        $approve->assertStatus(422);
    }
}
