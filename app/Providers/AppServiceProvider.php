<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\SalesChannels\ChannelManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ChannelManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api-admin', function (Request $request): Limit {
            $key = $request->user()?->getAuthIdentifier()
                ? 'user:'.$request->user()->getAuthIdentifier()
                : 'ip:'.$request->ip();

            return Limit::perMinute(120)->by($key);
        });

        RateLimiter::for('api-storefront', function (Request $request): Limit {
            return Limit::perMinute(120)->by('ip:'.$request->ip());
        });

        RateLimiter::for('api-auth', function (Request $request): Limit {
            $identifier = strtolower(trim((string) $request->input('username', $request->input('email', ''))));

            return Limit::perMinute(10)->by($identifier.'|'.$request->ip());
        });

        RateLimiter::for('api-analytics', function (Request $request): Limit {
            return Limit::perMinute(60)->by('ip:'.$request->ip());
        });

        RateLimiter::for('ai-chat', function (Request $request): Limit {
            $key = $request->user()?->getAuthIdentifier()
                ? 'user:'.$request->user()->getAuthIdentifier()
                : 'ip:'.$request->ip();

            $perMinute = max(1, (int) config('ai.rate_limits.messages_per_minute', 20));

            return Limit::perMinute($perMinute)->by($key);
        });
    }
}
