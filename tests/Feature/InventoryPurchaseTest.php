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
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryPurchaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_receive_increases_stock_and_logs_purchase_transactions(): void
    {
        $manager = User::query()->create([
            'name' => 'Inventory Manager',
            'username' => 'inv_mgr2',
            'email' => 'inv2@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::InventoryUser,
            'is_active' => true,
        ]);

        $warehouse = Inventory::query()->create([
            'name' => 'Main',
            'code' => 'MAIN2',
            'is_active' => true,
        ]);

        $category = Category::query()->create([
            'name' => 'Goods',
            'slug' => 'goods',
            'sort_order' => 0,
            'status' => CategoryStatus::Active,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Mug',
            'status' => ProductStatus::Active,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'title' => 'Default',
            'sku' => 'MUG-1',
            'selling_price' => 5,
            'cost_price' => 2,
            'is_default' => true,
            'status' => VariantStatus::Active,
        ]);

        Sanctum::actingAs($manager);

        $create = $this->postJson('/api/inventory-purchases', [
            'inventory_id' => $warehouse->id,
            'reference' => 'PO-100',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 25],
            ],
        ]);

        $create->assertCreated();
        $purchaseId = $create->json('data.id');

        $receive = $this->postJson("/api/inventory-purchases/{$purchaseId}/receive");
        $receive->assertOk();

        $this->assertDatabaseHas('inventory_purchases', [
            'id' => $purchaseId,
            'status' => InventoryTransferStatus::Approved->value,
        ]);

        $this->assertDatabaseHas('inventory_stock', [
            'inventory_id' => $warehouse->id,
            'variant_id' => $variant->id,
            'quantity' => 25,
        ]);

        $this->assertDatabaseHas('inventory_transactions', [
            'inventory_id' => $warehouse->id,
            'variant_id' => $variant->id,
            'type' => InventoryTransactionType::Purchase->value,
            'quantity' => 25,
            'balance_after' => 25,
        ]);

        $this->assertEquals(
            1,
            InventoryTransaction::query()->where('reference_id', $purchaseId)->count(),
        );
    }
}
