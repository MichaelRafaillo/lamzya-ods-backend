<?php

use App\Http\Middleware\EnsureStaffUser;
use App\Http\Middleware\EnsureStorefrontCustomer;
use App\Jobs\ReconcileAutomatedCollectionsJob;
use App\Jobs\RefreshExpiringChannelTokensJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->job(new ReconcileAutomatedCollectionsJob)->hourly();
        $schedule->job(new RefreshExpiringChannelTokensJob)->hourly();
    })
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->statefulApi();
        $middleware->alias([
            'staff' => EnsureStaffUser::class,
            'customer' => EnsureStorefrontCustomer::class,
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
