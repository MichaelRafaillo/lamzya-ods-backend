<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Models\Cart;
use App\Models\CmsPage;
use App\Models\Collection;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingRate;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RealisticSeedDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_builds_a_realistic_lamzya_jewelry_dataset(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThanOrEqual(30, Product::query()->count());
        $this->assertSame(
            Product::query()->count(),
            Product::query()->where('brand', 'Lamzya')->count(),
        );
        $this->assertTrue(Collection::query()->where('slug', 'necklaces')->exists());
        $this->assertTrue(Collection::query()->where('slug', 'mens-silver')->exists());

        $this->assertGreaterThanOrEqual(20, Customer::query()->count());
        $this->assertSame(
            0,
            Customer::query()->where('phone', 'not like', '+201%')->count(),
        );
        $this->assertTrue(
            Customer::query()->whereHas('addresses', fn ($q) => $q->where('country', 'Egypt'))->exists(),
        );

        $this->assertGreaterThanOrEqual(50, Order::query()->count());
        $this->assertGreaterThan(1, Order::query()->distinct()->count('status'));

        $this->assertGreaterThanOrEqual(3, Inventory::query()->count());
        $this->assertGreaterThanOrEqual(3, ShippingRate::query()->count());
        $this->assertTrue(Discount::query()->where('code', 'WELCOME10')->exists());
        $this->assertTrue(CmsPage::query()->where('slug', 'silver-care')->exists());
        $this->assertGreaterThan(0, Cart::query()->whereNotNull('abandoned_at')->count());
        $this->assertGreaterThan(100, AnalyticsEvent::query()->count());

        $this->assertTrue(User::query()->where('username', 'admin')->exists());
        $this->assertTrue(User::query()->where('username', 'nada.ops')->exists());
        $this->assertFalse(User::query()->where('username', 'tuser_debug')->exists());
    }
}
