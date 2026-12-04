<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\InventoryStockController;
use App\Http\Controllers\Api\InventoryPurchaseController;
use App\Http\Controllers\Api\InventoryTransferController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProductVariantController;
use App\Http\Controllers\Api\UserController;
use App\Enums\UserRole;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/roles', function () {
        $roles = collect(UserRole::cases())->map(fn (UserRole $role) => [
            'value' => $role->value,
            'label' => $role->label(),
        ])->values();

        return response()->json(['data' => $roles]);
    });

    Route::get('categories/options', [CategoryController::class, 'options']);
    Route::apiResource('categories', CategoryController::class);

    Route::get('customers/options', [CustomerController::class, 'options']);
    Route::apiResource('customers', CustomerController::class);

    Route::get('dashboard/daily', [DashboardController::class, 'daily']);

    Route::get('orders/assignment-stats', [OrderController::class, 'assignmentStats']);
    Route::post('orders/bulk-status', [OrderController::class, 'bulkTransitionStatus']);
    Route::post('orders/{order}/status', [OrderController::class, 'transitionStatus']);
    Route::post('orders/{order}/comments', [OrderController::class, 'addComment']);
    Route::put('orders/{order}/feedback', [OrderController::class, 'updateFeedback']);
    Route::apiResource('orders', OrderController::class);

    Route::get('inventories/options', [InventoryController::class, 'options']);
    Route::get('inventories/{inventory}/stock', [InventoryStockController::class, 'index']);
    Route::get('inventories/{inventory}/transactions', [InventoryStockController::class, 'transactions']);
    Route::put('inventories/{inventory}/stock/{variant}', [InventoryStockController::class, 'update']);
    Route::post('inventories/{inventory}/stock/{variant}/adjust', [InventoryStockController::class, 'adjust']);
    Route::post('inventories/{inventory}/stock/{variant}/reserve', [InventoryStockController::class, 'reserve']);
    Route::apiResource('inventories', InventoryController::class);

    Route::post('inventory-transfers/{inventory_transfer}/approve', [InventoryTransferController::class, 'approve']);
    Route::post('inventory-transfers/{inventory_transfer}/cancel', [InventoryTransferController::class, 'cancel']);
    Route::apiResource('inventory-transfers', InventoryTransferController::class)->except(['destroy']);

    Route::post('inventory-purchases/{inventory_purchase}/receive', [InventoryPurchaseController::class, 'receive']);
    Route::post('inventory-purchases/{inventory_purchase}/cancel', [InventoryPurchaseController::class, 'cancel']);
    Route::apiResource('inventory-purchases', InventoryPurchaseController::class)->except(['destroy']);

    Route::get('variants/options', [ProductVariantController::class, 'options']);
    Route::get('products/{product}/stock-summary', [ProductController::class, 'stockSummary']);
    Route::apiResource('products', ProductController::class);
    Route::post('products/{product}', [ProductController::class, 'updateViaPost']);

    Route::apiResource('users', UserController::class);
    // POST supports multipart avatar uploads (PHP does not populate files on PUT).
    Route::post('users/{user}', [UserController::class, 'update']);
});
