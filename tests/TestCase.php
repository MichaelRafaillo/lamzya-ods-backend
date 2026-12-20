<?php

namespace Tests;

use App\Models\Permission;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRbacCatalogIfNeeded();
    }

    /**
     * Ensure Spatie permission catalog exists for feature tests using RefreshDatabase.
     * (Trait methods override parent afterRefreshingDatabase, so we seed here instead.)
     */
    protected function seedRbacCatalogIfNeeded(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        if (Permission::query()->exists()) {
            return;
        }

        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
    }
}
