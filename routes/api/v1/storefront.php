<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Storefront\StorefrontHealthController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:api-storefront')->group(function (): void {
    Route::get('/health', StorefrontHealthController::class)->name('health');
});
