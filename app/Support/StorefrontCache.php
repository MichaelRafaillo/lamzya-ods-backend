<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

final class StorefrontCache
{
    public static function version(string $scope): int
    {
        return max(1, (int) Cache::get(self::versionKey($scope), 1));
    }

    public static function bump(string ...$scopes): void
    {
        foreach (array_unique($scopes) as $scope) {
            $next = self::version($scope) + 1;
            Cache::forever(self::versionKey($scope), $next);
        }
    }

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    public static function remember(string $scope, string $key, Closure $callback, ?int $ttlSeconds = null): mixed
    {
        $ttl = $ttlSeconds ?? (int) config('services.storefront.cache_ttl', 600);

        if ($ttl <= 0) {
            return $callback();
        }

        $versionedKey = sprintf('storefront:%s:v%d:%s', $scope, self::version($scope), $key);

        return Cache::remember($versionedKey, $ttl, $callback);
    }

    /**
     * @template TValue
     *
     * @param  Closure(): (TValue|null)  $callback
     * @return TValue|null
     */
    public static function rememberNotNull(string $scope, string $key, Closure $callback, ?int $ttlSeconds = null): mixed
    {
        $ttl = $ttlSeconds ?? (int) config('services.storefront.cache_ttl', 600);

        if ($ttl <= 0) {
            return $callback();
        }

        $versionedKey = sprintf('storefront:%s:v%d:%s', $scope, self::version($scope), $key);
        $cached = Cache::get($versionedKey);

        if ($cached !== null) {
            return $cached;
        }

        $value = $callback();

        if ($value !== null) {
            Cache::put($versionedKey, $value, $ttl);
        }

        return $value;
    }

    private static function versionKey(string $scope): string
    {
        return 'storefront:version:'.$scope;
    }
}
