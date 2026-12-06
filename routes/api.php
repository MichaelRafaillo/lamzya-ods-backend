<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Canonical versioned API surfaces
Route::prefix('v1/admin')->as('v1.admin.')->group(base_path('routes/api/v1/admin.php'));
Route::prefix('v1/storefront')->as('v1.storefront.')->group(base_path('routes/api/v1/storefront.php'));

// Backward-compatible unversioned admin alias for existing SPA clients (/api/*)
Route::as('legacy.admin.')->group(base_path('routes/api/admin_routes.php'));
