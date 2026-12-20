<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Storefront\StorefrontAccountController;
use App\Http\Controllers\Api\Storefront\StorefrontAddressController;
use App\Http\Controllers\Api\Storefront\StorefrontAnalyticsController;
use App\Http\Controllers\Api\Storefront\StorefrontAuthController;
use App\Http\Controllers\Api\Storefront\StorefrontCartController;
use App\Http\Controllers\Api\Storefront\StorefrontCatalogController;
use App\Http\Controllers\Api\Storefront\StorefrontCollectionController;
use App\Http\Controllers\Api\Storefront\StorefrontCheckoutController;
use App\Http\Controllers\Api\Storefront\StorefrontCmsController;
use App\Http\Controllers\Api\Storefront\StorefrontHealthController;
use App\Http\Controllers\Api\Storefront\StorefrontPixelController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:api-storefront')->group(function (): void {
    Route::get('/health', StorefrontHealthController::class)->name('health');

    Route::get('/slugs', [StorefrontCatalogController::class, 'slugs'])->name('slugs');

    Route::get('/collections', [StorefrontCollectionController::class, 'index'])->name('collections.index');
    Route::get('/collections/{slug}', [StorefrontCollectionController::class, 'show'])->name('collections.show');

    Route::get('/products', [StorefrontCatalogController::class, 'index'])->name('products.index');
    Route::get('/products/{slug}', [StorefrontCatalogController::class, 'show'])->name('products.show');

    Route::get('/cms/pages/{slug}', [StorefrontCmsController::class, 'showPage'])->name('cms.pages.show');
    Route::get('/cms/banners', [StorefrontCmsController::class, 'banners'])->name('cms.banners.index');

    Route::post('/analytics/events', [StorefrontAnalyticsController::class, 'store'])
        ->middleware('throttle:api-analytics')
        ->name('analytics.events');

    Route::prefix('auth')->as('auth.')->group(function (): void {
        Route::post('/register', [StorefrontAuthController::class, 'register'])
            ->middleware('throttle:api-auth')
            ->name('register');
        Route::post('/login', [StorefrontAuthController::class, 'login'])
            ->middleware('throttle:api-auth')
            ->name('login');

        Route::middleware(['auth:sanctum', 'customer'])->group(function (): void {
            Route::get('/me', [StorefrontAuthController::class, 'me'])->name('me');
            Route::post('/logout', [StorefrontAuthController::class, 'logout'])->name('logout');
        });
    });

    Route::prefix('account')->as('account.')->middleware(['auth:sanctum', 'customer'])->group(function (): void {
        Route::put('/profile', [StorefrontAccountController::class, 'updateProfile'])->name('profile.update');
        Route::apiResource('addresses', StorefrontAddressController::class);
        Route::get('/orders', [StorefrontAccountController::class, 'orders'])->name('orders.index');
        Route::get('/orders/{number}', [StorefrontAccountController::class, 'showOrder'])
            ->whereNumber('number')
            ->name('orders.show');
    });

    Route::prefix('cart')->as('cart.')->group(function (): void {
        Route::get('/', [StorefrontCartController::class, 'show'])->name('show');
        Route::post('/items', [StorefrontCartController::class, 'addItem'])->name('items.store');
        Route::put('/items/{variant}', [StorefrontCartController::class, 'updateItem'])
            ->whereNumber('variant')
            ->name('items.update');
        Route::delete('/items/{variant}', [StorefrontCartController::class, 'removeItem'])
            ->whereNumber('variant')
            ->name('items.destroy');
        Route::post('/discount', [StorefrontCartController::class, 'applyDiscount'])->name('discount.apply');
        Route::delete('/discount', [StorefrontCartController::class, 'removeDiscount'])->name('discount.remove');
    });

    Route::prefix('checkout')->as('checkout.')->group(function (): void {
        Route::post('/progress', [StorefrontCheckoutController::class, 'progress'])->name('progress');
        Route::post('/summary', [StorefrontCheckoutController::class, 'summary'])->name('summary');
        Route::post('/place-order', [StorefrontCheckoutController::class, 'placeOrder'])->name('place-order');
    });

    Route::get('/orders/{number}', [StorefrontCheckoutController::class, 'showOrder'])
        ->whereNumber('number')
        ->name('orders.show');

    Route::get('/sales-channels/meta/pixel', [StorefrontPixelController::class, 'metaPixel'])
        ->name('sales-channels.meta.pixel');
    Route::get('/sales-channels/google/tag', [StorefrontPixelController::class, 'googleTag'])
        ->name('sales-channels.google.tag');
    Route::get('/sales-channels/tiktok/pixel', [StorefrontPixelController::class, 'tiktokPixel'])
        ->name('sales-channels.tiktok.pixel');
});
