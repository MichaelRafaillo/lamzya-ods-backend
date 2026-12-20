<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SalesChannels\SalesChannelOAuthController;
use Illuminate\Support\Facades\Route;

// Canonical versioned API surfaces
Route::prefix('v1/admin')->as('v1.admin.')->group(base_path('routes/api/v1/admin.php'));
Route::prefix('v1/storefront')->as('v1.storefront.')->group(base_path('routes/api/v1/storefront.php'));

// Backward-compatible unversioned admin alias for existing SPA clients (/api/*)
Route::as('legacy.admin.')->group(base_path('routes/api/admin_routes.php'));

// Public OAuth callbacks (no auth required — provider redirects here)
Route::get('v1/admin/sales-channels/oauth/{providerKey}/callback', [SalesChannelOAuthController::class, 'callback'])
    ->name('sales-channels.oauth.callback');
