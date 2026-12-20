<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\Admin\AppLogService;
use App\Services\Admin\AuthService;
use App\Services\Admin\DashboardService;
use App\Services\Admin\UserService;
use App\Services\Catalog\CollectionService;
use App\Services\Catalog\ProductService;
use App\Services\Customers\CustomerService;
use App\Services\Inventory\InventoryPurchaseService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\InventoryStockService;
use App\Services\Inventory\InventoryTransactionService;
use App\Services\Inventory\InventoryTransferService;
use App\Services\Orders\OrderService;
use App\Support\MediaStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseOneArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_v1_health_endpoint_is_public(): void
    {
        $this->getJson('/api/v1/storefront/health')
            ->assertOk()
            ->assertExactJson([
                'status' => 'ok',
                'surface' => 'storefront',
                'version' => 'v1',
            ]);
    }

    public function test_v1_admin_routes_and_legacy_api_alias_have_parity(): void
    {
        $admin = User::query()->create([
            'name' => 'Platform Admin',
            'username' => 'platform_admin',
            'email' => 'platform_admin@lamzya-ods.test',
            'password' => bcrypt('secret123'),
            'role' => UserRole::Administrator,
            'is_active' => true,
        ]);

        // Unauthenticated requests are rejected on both v1/admin and legacy /api
        $this->getJson('/api/v1/admin/role-options')->assertUnauthorized();
        $this->getJson('/api/role-options')->assertUnauthorized();

        // Login works on /api/v1/admin/auth/login
        $login = $this->postJson('/api/v1/admin/auth/login', [
            'username' => 'platform_admin',
            'password' => 'secret123',
        ]);

        $login->assertOk()
            ->assertJsonPath('data.user.username', 'platform_admin')
            ->assertJsonStructure(['data' => ['token', 'user']]);

        Sanctum::actingAs($admin);

        $v1Roles = $this->getJson('/api/v1/admin/role-options')->assertOk()->json('data');
        $legacyRoles = $this->getJson('/api/role-options')->assertOk()->json('data');

        $this->assertSame($legacyRoles, $v1Roles);
        $this->assertNotEmpty($v1Roles);

        // Creating a collection via v1/admin is immediately visible via legacy /api
        $created = $this->postJson('/api/v1/admin/collections', [
            'name' => 'Home Fragrance',
            'status' => 'active',
            'type' => 'manual',
        ])->assertCreated();

        $collectionId = $created->json('data.id');

        $this->getJson("/api/collections/{$collectionId}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Home Fragrance');
    }

    public function test_media_storage_supports_both_public_and_s3_disks(): void
    {
        Storage::fake('public');
        Storage::fake('s3');

        // 1. Public disk mode
        Config::set('filesystems.media_disk', 'public');
        Config::set('app.url', 'http://localhost:8088');

        $publicFile = UploadedFile::fake()->create('candle.jpg', 32, 'image/jpeg');
        $publicPath = MediaStorage::store($publicFile, 'products');

        Storage::disk('public')->assertExists($publicPath);
        $this->assertStringEndsWith('/storage/'.$publicPath, (string) ProductImage::publicUrl($publicPath));

        MediaStorage::delete($publicPath);
        Storage::disk('public')->assertMissing($publicPath);

        // 2. S3 disk mode
        Config::set('filesystems.media_disk', 's3');
        Config::set('filesystems.disks.s3.url', 'https://cdn.lamzya.com');

        $s3File = UploadedFile::fake()->create('diffuser.jpg', 32, 'image/jpeg');
        $s3Path = MediaStorage::store($s3File, 'products');

        Storage::disk('s3')->assertExists($s3Path);

        $user = new User(['avatar' => $s3Path]);
        $this->assertNotEmpty($user->avatar_url);
        $this->assertSame(Storage::disk('s3')->url($s3Path), ProductImage::publicUrl($s3Path));

        // External URLs pass through untouched and are never deleted from storage
        $external = 'https://images.lamzya.com/external/hero.webp';
        $this->assertSame($external, MediaStorage::url($external));
        MediaStorage::delete($external);

        MediaStorage::delete($s3Path);
        Storage::disk('s3')->assertMissing($s3Path);
    }

    public function test_all_modular_services_resolve_from_container(): void
    {
        $serviceClasses = [
            ProductService::class,
            CollectionService::class,
            InventoryService::class,
            InventoryStockService::class,
            InventoryTransactionService::class,
            InventoryPurchaseService::class,
            InventoryTransferService::class,
            OrderService::class,
            CustomerService::class,
            AuthService::class,
            UserService::class,
            DashboardService::class,
            AppLogService::class,
        ];

        foreach ($serviceClasses as $serviceClass) {
            $this->assertInstanceOf($serviceClass, app($serviceClass));
        }
    }
}
