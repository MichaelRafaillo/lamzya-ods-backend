<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Storefront\StorefrontCatalogController;
use App\Http\Controllers\Api\Storefront\StorefrontCategoryController;
use App\Http\Controllers\Api\Storefront\StorefrontCmsController;
use App\Http\Controllers\Api\Storefront\StorefrontHealthController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:api-storefront')->group(function (): void {
    Route::get('/health', StorefrontHealthController::class)->name('health');

    Route::get('/slugs', [StorefrontCatalogController::class, 'slugs'])->name('slugs');

    Route::get('/categories', [StorefrontCategoryController::class, 'index'])->name('categories.index');
    Route::get('/categories/{slug}', [StorefrontCategoryController::class, 'show'])->name('categories.show');

    Route::get('/products', [StorefrontCatalogController::class, 'index'])->name('products.index');
    Route::get('/products/{slug}', [StorefrontCatalogController::class, 'show'])->name('products.show');

    Route::get('/cms/pages/{slug}', [StorefrontCmsController::class, 'showPage'])->name('cms.pages.show');
    Route::get('/cms/banners', [StorefrontCmsController::class, 'banners'])->name('cms.banners.index');
});
