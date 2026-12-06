<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CmsBannerController;
use App\Http\Controllers\Api\CmsPageController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DiscountController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\InventoryPurchaseController;
use App\Http\Controllers\Api\InventoryStockController;
use App\Http\Controllers\Api\InventoryTransferController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProductVariantController;
use App\Http\Controllers\Api\ShippingRateController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->as('auth.')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:api-auth')
        ->name('login');

    Route::middleware(['auth:sanctum', 'staff', 'throttle:api-admin'])->group(function (): void {
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('/logout-all', [AuthController::class, 'logoutAll'])->name('logout-all');
    });
});

Route::middleware(['auth:sanctum', 'staff', 'throttle:api-admin'])->group(function (): void {
    Route::get('/roles', [UserController::class, 'roles'])->name('roles.index');

    Route::get('categories/options', [CategoryController::class, 'options'])->name('categories.options');
    Route::apiResource('categories', CategoryController::class);
    Route::post('categories/{category}', [CategoryController::class, 'updateViaPost'])->name('categories.update-via-post');

    Route::apiResource('cms-pages', CmsPageController::class);
    Route::apiResource('cms-banners', CmsBannerController::class);
    Route::post('cms-banners/{cms_banner}', [CmsBannerController::class, 'updateViaPost'])->name('cms-banners.update-via-post');

    Route::apiResource('shipping-rates', ShippingRateController::class);
    Route::apiResource('discounts', DiscountController::class);

    Route::get('customers/options', [CustomerController::class, 'options'])->name('customers.options');
    Route::apiResource('customers', CustomerController::class);

    Route::get('dashboard/daily', [DashboardController::class, 'daily'])->name('dashboard.daily');

    Route::get('orders/assignment-stats', [OrderController::class, 'assignmentStats'])->name('orders.assignment-stats');
    Route::post('orders/bulk-status', [OrderController::class, 'bulkTransitionStatus'])->name('orders.bulk-status');
    Route::post('orders/{order}/status', [OrderController::class, 'transitionStatus'])->name('orders.transition-status');
    Route::post('orders/{order}/comments', [OrderController::class, 'addComment'])->name('orders.comments.store');
    Route::put('orders/{order}/feedback', [OrderController::class, 'updateFeedback'])->name('orders.feedback.update');
    Route::apiResource('orders', OrderController::class);

    Route::get('inventories/options', [InventoryController::class, 'options'])->name('inventories.options');
    Route::get('inventories/{inventory}/stock', [InventoryStockController::class, 'index'])->name('inventories.stock.index');
    Route::get('inventories/{inventory}/transactions', [InventoryStockController::class, 'transactions'])->name('inventories.transactions.index');
    Route::put('inventories/{inventory}/stock/{variant}', [InventoryStockController::class, 'update'])->name('inventories.stock.update');
    Route::post('inventories/{inventory}/stock/{variant}/adjust', [InventoryStockController::class, 'adjust'])->name('inventories.stock.adjust');
    Route::post('inventories/{inventory}/stock/{variant}/reserve', [InventoryStockController::class, 'reserve'])->name('inventories.stock.reserve');
    Route::apiResource('inventories', InventoryController::class);

    Route::post('inventory-transfers/{inventory_transfer}/approve', [InventoryTransferController::class, 'approve'])->name('inventory-transfers.approve');
    Route::post('inventory-transfers/{inventory_transfer}/cancel', [InventoryTransferController::class, 'cancel'])->name('inventory-transfers.cancel');
    Route::apiResource('inventory-transfers', InventoryTransferController::class)->except(['destroy']);

    Route::post('inventory-purchases/{inventory_purchase}/receive', [InventoryPurchaseController::class, 'receive'])->name('inventory-purchases.receive');
    Route::post('inventory-purchases/{inventory_purchase}/cancel', [InventoryPurchaseController::class, 'cancel'])->name('inventory-purchases.cancel');
    Route::apiResource('inventory-purchases', InventoryPurchaseController::class)->except(['destroy']);

    Route::get('variants/options', [ProductVariantController::class, 'options'])->name('variants.options');
    Route::get('products/{product}/stock-summary', [ProductController::class, 'stockSummary'])->name('products.stock-summary');
    Route::apiResource('products', ProductController::class);
    Route::post('products/{product}', [ProductController::class, 'updateViaPost'])->name('products.update-via-post');

    Route::apiResource('users', UserController::class);
    // POST supports multipart avatar uploads (PHP does not populate files on PUT).
    Route::post('users/{user}', [UserController::class, 'update'])->name('users.update-via-post');
});
