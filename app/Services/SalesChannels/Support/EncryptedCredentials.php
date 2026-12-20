<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Support;

use App\Models\SalesChannelConnection;
use App\Models\SalesChannelCredential;

final class EncryptedCredentials
{
    /**
     * Upsert credential fields for a connection. Only non-null values are written.
     *
     * @param  array<string, mixed>  $fields
     */
    public static function update(SalesChannelConnection $connection, array $fields): SalesChannelCredential
    {
        $credential = $connection->credentials ?? new SalesChannelCredential(['connection_id' => $connection->id]);

        $allowed = ['app_id', 'app_secret', 'access_token', 'refresh_token', 'extra'];

        foreach ($allowed as $key) {
            if (array_key_exists($key, $fields) && $fields[$key] !== null) {
                $credential->{$key} = $fields[$key];
            }
        }

        $credential->save();

        return $credential;
    }

    /**
     * Return a safe representation for the SPA (no secrets).
     *
     * @return array<string, mixed>
     */
    public static function masked(SalesChannelConnection $connection): array
    {
        $credential = $connection->credentials;

        if (! $credential) {
            return [
                'has_app_credentials' => false,
                'has_app_id' => false,
                'has_app_secret' => false,
                'has_access_token' => false,
                'masked_app_id' => null,
                'masked_app_secret' => null,
                'app_id_masked' => null,
                'app_secret_masked' => null,
            ];
        }

        $maskedId = $credential->maskedAppId();
        $maskedSecret = $credential->maskedAppSecret();

        return [
            'has_app_credentials' => $credential->hasAppCredentials(),
            'has_app_id' => filled($credential->app_id),
            'has_app_secret' => filled($credential->app_secret),
            'has_access_token' => $credential->hasAccessToken(),
            'masked_app_id' => $maskedId,
            'masked_app_secret' => $maskedSecret,
            'app_id_masked' => $maskedId,
            'app_secret_masked' => $maskedSecret,
        ];
    }
}
