<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AbandonedCheckoutController;
use App\Http\Controllers\Api\AiAuditLogController;
use App\Http\Controllers\Api\AiConversationController;
use App\Http\Controllers\Api\AiSettingController;
use App\Http\Controllers\Api\AiUsageController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CollectionController;
use App\Http\Controllers\Api\CmsBannerController;
use App\Http\Controllers\Api\CmsMediaController;
use App\Http\Controllers\Api\CmsPageController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CustomerSegmentController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DiscountController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\InventoryPurchaseController;
use App\Http\Controllers\Api\InventoryStockController;
use App\Http\Controllers\Api\InventoryTransferController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProductVariantController;
use App\Http\Controllers\Api\RbacAuditLogController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SalesChannels\SalesChannelAssetController;
use App\Http\Controllers\Api\SalesChannels\SalesChannelCatalogController;
use App\Http\Controllers\Api\SalesChannels\SalesChannelController;
use App\Http\Controllers\Api\SalesChannels\SalesChannelCredentialController;
use App\Http\Controllers\Api\SalesChannels\SalesChannelDiagnosticsController;
use App\Http\Controllers\Api\SalesChannels\SalesChannelOAuthController;
use App\Http\Controllers\Api\SalesChannels\SalesChannelProductController;
use App\Http\Controllers\Api\SalesChannels\SalesChannelTrackingController;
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
    Route::get('/role-options', [UserController::class, 'roles'])->name('role-options.index');

    Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');
    Route::get('rbac-audit-logs', [RbacAuditLogController::class, 'index'])->name('rbac-audit-logs.index');
    Route::post('roles/{role}/duplicate', [RoleController::class, 'duplicate'])->name('roles.duplicate');
    Route::apiResource('roles', RoleController::class);

    Route::get('collections/options', [CollectionController::class, 'options'])->name('collections.options');
    Route::post('collections/preview-count', [CollectionController::class, 'previewCount'])->name('collections.preview-count');
    Route::apiResource('collections', CollectionController::class);
    Route::post('collections/{collection}', [CollectionController::class, 'updateViaPost'])->name('collections.update-via-post');

    Route::get('cms-section-types', [CmsPageController::class, 'sectionTypes'])->name('cms-section-types.index');
    Route::post('cms-media', [CmsMediaController::class, 'store'])->name('cms-media.store');
    Route::apiResource('cms-pages', CmsPageController::class);
    Route::apiResource('cms-banners', CmsBannerController::class);
    Route::post('cms-banners/{cms_banner}', [CmsBannerController::class, 'updateViaPost'])->name('cms-banners.update-via-post');

    Route::apiResource('shipping-rates', ShippingRateController::class);
    Route::apiResource('discounts', DiscountController::class);

    Route::get('customers/options', [CustomerController::class, 'options'])->name('customers.options');
    Route::post('customers/{customer}/comments', [CustomerController::class, 'addComment'])
        ->name('customers.comments.store');
    Route::apiResource('customers', CustomerController::class);

    Route::get('customer-segments/options', [CustomerSegmentController::class, 'options'])
        ->name('customer-segments.options');
    Route::post('customer-segments/preview', [CustomerSegmentController::class, 'preview'])
        ->name('customer-segments.preview');
    Route::post('customer-segments/{customer_segment}/duplicate', [CustomerSegmentController::class, 'duplicate'])
        ->name('customer-segments.duplicate');
    Route::post('customer-segments/{customer_segment}/sync', [CustomerSegmentController::class, 'sync'])
        ->name('customer-segments.sync');
    Route::apiResource('customer-segments', CustomerSegmentController::class);

    Route::get('dashboard/daily', [DashboardController::class, 'daily'])->name('dashboard.daily');
    Route::get('analytics/overview', [AnalyticsController::class, 'overview'])->name('analytics.overview');
    Route::get('analytics/reports', [AnalyticsController::class, 'reports'])->name('analytics.reports.index');
    Route::get('analytics/reports/{report}', [AnalyticsController::class, 'report'])->name('analytics.reports.show');

    Route::get('orders/assignment-stats', [OrderController::class, 'assignmentStats'])->name('orders.assignment-stats');
    Route::post('orders/bulk-status', [OrderController::class, 'bulkTransitionStatus'])->name('orders.bulk-status');
    Route::post('orders/{order}/status', [OrderController::class, 'transitionStatus'])->name('orders.transition-status');
    Route::post('orders/{order}/comments', [OrderController::class, 'addComment'])->name('orders.comments.store');
    Route::put('orders/{order}/feedback', [OrderController::class, 'updateFeedback'])->name('orders.feedback.update');
    Route::apiResource('orders', OrderController::class);

    Route::get('abandoned-checkouts', [AbandonedCheckoutController::class, 'index'])->name('abandoned-checkouts.index');
    Route::get('abandoned-checkouts/{abandoned_checkout}', [AbandonedCheckoutController::class, 'show'])
        ->whereNumber('abandoned_checkout')
        ->name('abandoned-checkouts.show');
    Route::put('abandoned-checkouts/{abandoned_checkout}/note', [AbandonedCheckoutController::class, 'updateNote'])
        ->whereNumber('abandoned_checkout')
        ->name('abandoned-checkouts.note');
    Route::post('abandoned-checkouts/{abandoned_checkout}/send-recovery', [AbandonedCheckoutController::class, 'sendRecovery'])
        ->whereNumber('abandoned_checkout')
        ->name('abandoned-checkouts.send-recovery');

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

    Route::get('users/{user}/permissions', [UserController::class, 'effectivePermissions'])
        ->name('users.permissions');
    Route::apiResource('users', UserController::class);
    // POST supports multipart avatar uploads (PHP does not populate files on PUT).
    Route::post('users/{user}', [UserController::class, 'update'])->name('users.update-via-post');

    Route::get('ai/status', [AiSettingController::class, 'status'])->name('ai.status');
    Route::get('ai/settings', [AiSettingController::class, 'show'])->name('ai.settings.show');
    Route::put('ai/settings', [AiSettingController::class, 'update'])->name('ai.settings.update');
    Route::post('ai/settings/test', [AiSettingController::class, 'test'])->name('ai.settings.test');
    Route::get('ai/audit-logs', [AiAuditLogController::class, 'index'])->name('ai.audit-logs.index');
    Route::get('ai/usage', [AiUsageController::class, 'overview'])->name('ai.usage.overview');

    Route::get('ai/conversations', [AiConversationController::class, 'index'])->name('ai.conversations.index');
    Route::post('ai/conversations', [AiConversationController::class, 'store'])->name('ai.conversations.store');
    Route::get('ai/conversations/{ai_conversation}', [AiConversationController::class, 'show'])
        ->whereNumber('ai_conversation')
        ->name('ai.conversations.show');
    Route::get('ai/conversations/{ai_conversation}/messages', [AiConversationController::class, 'messages'])
        ->whereNumber('ai_conversation')
        ->name('ai.conversations.messages.index');
    Route::delete('ai/conversations/{ai_conversation}', [AiConversationController::class, 'destroy'])
        ->whereNumber('ai_conversation')
        ->name('ai.conversations.destroy');
    Route::post('ai/conversations/{ai_conversation}/messages', [AiConversationController::class, 'storeMessage'])
        ->middleware('throttle:ai-chat')
        ->whereNumber('ai_conversation')
        ->name('ai.conversations.messages.store');

    // Sales Channels
    Route::prefix('sales-channels')->as('sales-channels.')->group(function (): void {
        Route::get('/', [SalesChannelController::class, 'index'])->name('index');
        Route::get('/{providerKey}', [SalesChannelController::class, 'show'])->name('show');

        Route::put('/{providerKey}/credentials', [SalesChannelCredentialController::class, 'update'])
            ->name('credentials.update');

        Route::post('/{providerKey}/oauth/start', [SalesChannelOAuthController::class, 'start'])
            ->name('oauth.start');
        Route::post('/{providerKey}/disconnect', [SalesChannelOAuthController::class, 'disconnect'])
            ->name('disconnect');

        Route::get('/{providerKey}/assets', [SalesChannelAssetController::class, 'index'])->name('assets.index');
        Route::post('/{providerKey}/assets/select', [SalesChannelAssetController::class, 'select'])
            ->name('assets.select');

        Route::post('/{providerKey}/catalog/sync', [SalesChannelCatalogController::class, 'sync'])
            ->name('catalog.sync');
        Route::get('/{providerKey}/catalog/sync-runs', [SalesChannelCatalogController::class, 'syncRuns'])
            ->name('catalog.sync-runs');

        Route::get('/{providerKey}/products', [SalesChannelProductController::class, 'index'])
            ->name('products.index');
        Route::post('/{providerKey}/products/bulk-publish', [SalesChannelProductController::class, 'bulkPublish'])
            ->name('products.bulk-publish');
        Route::post('/{providerKey}/products/bulk-exclude', [SalesChannelProductController::class, 'bulkExclude'])
            ->name('products.bulk-exclude');
        Route::post('/{providerKey}/products/retry-failed', [SalesChannelProductController::class, 'retryFailed'])
            ->name('products.retry-failed');
        Route::get('/{providerKey}/products/{product}/override', [SalesChannelProductController::class, 'showOverride'])
            ->name('products.override.show');
        Route::put('/{providerKey}/products/{product}/override', [SalesChannelProductController::class, 'upsertOverride'])
            ->name('products.override.update');
        Route::delete('/{providerKey}/products/{product}/override', [SalesChannelProductController::class, 'deleteOverride'])
            ->name('products.override.destroy');

        Route::get('/{providerKey}/tracking', [SalesChannelTrackingController::class, 'show'])
            ->name('tracking.show');
        Route::put('/{providerKey}/tracking', [SalesChannelTrackingController::class, 'update'])
            ->name('tracking.update');
        Route::post('/{providerKey}/tracking/test-event', [SalesChannelTrackingController::class, 'testEvent'])
            ->name('tracking.test-event');

        Route::get('/{providerKey}/diagnostics', [SalesChannelDiagnosticsController::class, 'index'])
            ->name('diagnostics.index');
    });
});
