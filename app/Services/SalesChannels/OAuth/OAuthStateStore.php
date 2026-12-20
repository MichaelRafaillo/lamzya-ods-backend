<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\OAuth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class OAuthStateStore
{
    private const PREFIX = 'sales_channel_oauth:';

    private const TTL_SECONDS = 600; // 10 minutes

    /**
     * Generate and store a signed CSRF state parameter.
     *
     * @return string The state token to include in the OAuth URL
     */
    public static function create(string $providerKey, int $userId): string
    {
        $state = Str::random(64);

        Cache::put(self::PREFIX . $state, [
            'provider_key' => $providerKey,
            'user_id' => $userId,
        ], self::TTL_SECONDS);

        return $state;
    }

    /**
     * Validate and consume a state token.
     *
     * @return array{provider_key: string, user_id: int}|null
     */
    public static function consume(string $state): ?array
    {
        $key = self::PREFIX . $state;
        $data = Cache::get($key);

        if (! is_array($data) || ! isset($data['provider_key'], $data['user_id'])) {
            return null;
        }

        Cache::forget($key);

        return $data;
    }
}
