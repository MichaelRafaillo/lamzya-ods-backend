<?php

declare(strict_types=1);

namespace App\Support;

use App\Jobs\SendStorefrontRevalidationWebhook;
use Illuminate\Support\Facades\DB;

final class StorefrontInvalidator
{
    /**
     * @param  list<string>  $tags
     * @param  list<string>  $paths
     */
    public static function invalidateCatalog(array $tags = [], array $paths = []): void
    {
        DB::afterCommit(static function () use ($tags, $paths): void {
            StorefrontCache::bump('catalog');
            self::dispatchWebhookIfConfigured(
                array_values(array_unique(['catalog', ...$tags])),
                array_values(array_unique($paths)),
            );
        });
    }

    /**
     * @param  list<string>  $tags
     * @param  list<string>  $paths
     */
    public static function invalidateCms(array $tags = [], array $paths = []): void
    {
        DB::afterCommit(static function () use ($tags, $paths): void {
            StorefrontCache::bump('cms', 'catalog');
            self::dispatchWebhookIfConfigured(
                array_values(array_unique(['cms', ...$tags])),
                array_values(array_unique($paths)),
            );
        });
    }

    /**
     * @param  list<string>  $tags
     * @param  list<string>  $paths
     */
    private static function dispatchWebhookIfConfigured(array $tags, array $paths): void
    {
        if (blank(config('services.storefront.revalidate_url'))) {
            return;
        }

        SendStorefrontRevalidationWebhook::dispatch($tags, $paths);
    }
}
