<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Adapters\Google;

use App\Enums\SalesChannelConnectionStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesChannelConnection;
use App\Models\SalesChannelProductLink;
use App\Models\SalesChannelProductOverride;
use App\Services\SalesChannels\Catalog\ProductMapper;
use App\Services\SalesChannels\Contracts\SalesChannelAdapterInterface;
use App\Services\SalesChannels\OAuth\OAuthStateStore;
use App\Services\SalesChannels\Support\EncryptedCredentials;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GoogleAdapter implements SalesChannelAdapterInterface
{
    public function __construct(
        private readonly GoogleOAuthClient $oauth,
        private readonly GoogleMerchantClient $merchant,
        private readonly ProductMapper $mapper,
    ) {}

    public function providerKey(): string
    {
        return 'google';
    }

    public function health(SalesChannelConnection $connection): array
    {
        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAppCredentials()) {
            return [
                'status' => 'requires_configuration',
                'message' => 'Google Client ID and Client Secret are required.',
            ];
        }

        if (! $credential->hasAccessToken()) {
            return [
                'status' => 'not_connected',
                'message' => 'OAuth connection has not been completed.',
            ];
        }

        try {
            $token = $this->accessToken($connection);
            $info = $this->oauth->userInfo($token);

            if (filled($info['email'] ?? null) || filled($info['id'] ?? null)) {
                return [
                    'status' => 'connected',
                    'message' => 'Connected to Google as ' . ($info['email'] ?? $info['id']),
                    'details' => [
                        'email' => $info['email'] ?? null,
                        'name' => $info['name'] ?? null,
                    ],
                ];
            }

            return [
                'status' => 'requires_attention',
                'message' => 'Google token validation failed.',
            ];
        } catch (\Throwable $e) {
            Log::warning('Google health check failed', ['error' => $e->getMessage()]);

            return [
                'status' => 'requires_attention',
                'message' => 'Health check failed: ' . $e->getMessage(),
            ];
        }
    }

    public function connect(SalesChannelConnection $connection, array $options = []): string
    {
        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAppCredentials()) {
            throw new \RuntimeException('Google Client ID and Client Secret must be configured before connecting.');
        }

        $userId = (int) ($options['user_id'] ?? 0);
        if ($userId === 0) {
            throw new \RuntimeException('User context required for OAuth.');
        }

        $state = OAuthStateStore::create('google', $userId);
        $connection->update(['status' => SalesChannelConnectionStatus::Connecting]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => $credential->app_id,
            'redirect_uri' => $this->buildRedirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', (array) config('sales_channels.google.scopes', [])),
            'state' => $state,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
        ]);
    }

    public function handleOAuthCallback(SalesChannelConnection $connection, array $params): void
    {
        $code = (string) ($params['code'] ?? '');

        if ($code === '') {
            $error = $params['error_description'] ?? $params['error'] ?? 'No authorization code received.';
            $connection->update([
                'status' => SalesChannelConnectionStatus::RequiresAttention,
                'health' => ['error' => $error],
            ]);

            throw new \RuntimeException("OAuth failed: {$error}");
        }

        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAppCredentials()) {
            throw new \RuntimeException('Credentials missing on connection.');
        }

        $tokenData = $this->oauth->exchangeCode(
            $credential->app_id,
            $credential->app_secret,
            $this->buildRedirectUri(),
            $code,
        );

        $accessToken = $tokenData['access_token'] ?? null;

        if (! $accessToken) {
            $error = $tokenData['error_description'] ?? $tokenData['error'] ?? 'Failed to exchange authorization code.';
            $connection->update(['status' => SalesChannelConnectionStatus::RequiresAttention]);

            throw new \RuntimeException("Token exchange failed: {$error}");
        }

        $fields = ['access_token' => $accessToken];
        if (filled($tokenData['refresh_token'] ?? null)) {
            $fields['refresh_token'] = $tokenData['refresh_token'];
        }

        EncryptedCredentials::update($connection, $fields);

        $expiresIn = (int) ($tokenData['expires_in'] ?? 3600);

        $connection->update([
            'status' => SalesChannelConnectionStatus::Connected,
            'connected_at' => now(),
            'token_expires_at' => now()->addSeconds($expiresIn),
        ]);
    }

    public function disconnect(SalesChannelConnection $connection): void
    {
        $credential = $connection->credentials;

        if ($credential && $credential->hasAccessToken()) {
            try {
                $this->oauth->revoke($credential->access_token);
            } catch (\Throwable $e) {
                Log::warning('Google disconnect: failed to revoke token', ['error' => $e->getMessage()]);
            }

            $credential->update([
                'access_token' => null,
                'refresh_token' => null,
            ]);
        }

        $connection->assets()->update(['is_selected' => false]);
        $connection->update([
            'status' => SalesChannelConnectionStatus::Disconnected,
            'connected_at' => null,
            'token_expires_at' => null,
        ]);
    }

    public function listAssets(SalesChannelConnection $connection): array
    {
        $token = $this->accessToken($connection);
        $assets = [];

        $authInfo = $this->merchant->get($token, 'accounts/authinfo');
        if (! $authInfo->successful()) {
            throw new \RuntimeException($authInfo->json('error.message') ?? 'Unable to list Merchant Center accounts.');
        }

        foreach (($authInfo->json('accountIdentifiers') ?? []) as $identifier) {
            $merchantId = (string) ($identifier['merchantId'] ?? $identifier['aggregatorId'] ?? '');
            if ($merchantId === '') {
                continue;
            }

            $name = 'Merchant Center ' . $merchantId;
            try {
                $account = $this->merchant->get($token, "{$merchantId}/accounts/{$merchantId}");
                if ($account->successful() && filled($account->json('name'))) {
                    $name = (string) $account->json('name');
                }
            } catch (\Throwable $e) {
                Log::info('Google listAssets: account lookup skipped', [
                    'merchant_id' => $merchantId,
                    'error' => $e->getMessage(),
                ]);
            }

            $assets[] = [
                'type' => 'merchant_account',
                'external_id' => $merchantId,
                'name' => $name,
                'meta' => [
                    'aggregator_id' => $identifier['aggregatorId'] ?? null,
                ],
            ];
        }

        return $assets;
    }

    public function selectAssets(SalesChannelConnection $connection, array $selections): void
    {
        $typesToUpdate = array_keys($selections);
        $connection->assets()
            ->whereIn('type', $typesToUpdate)
            ->update(['is_selected' => false]);

        foreach ($selections as $type => $externalId) {
            $externalIds = is_array($externalId) ? $externalId : [$externalId];

            foreach ($externalIds as $id) {
                $connection->assets()
                    ->where('type', $type)
                    ->where('external_id', (string) $id)
                    ->update(['is_selected' => true]);
            }
        }
    }

    public function syncProduct(SalesChannelConnection $connection, Product $product, ?ProductVariant $variant = null): array
    {
        $merchantAccount = $connection->selectedAsset('merchant_account');

        if (! $merchantAccount) {
            return ['success' => false, 'message' => 'No Merchant Center account selected.'];
        }

        $override = SalesChannelProductOverride::query()
            ->where('connection_id', $connection->id)
            ->where('product_id', $product->id)
            ->first();

        $item = $this->mapper->toGoogleMerchantProduct($product, $variant, $override);

        try {
            $token = $this->accessToken($connection);
            $response = $this->merchant->post(
                $token,
                "{$merchantAccount->external_id}/products",
                $item,
            );

            if ($response->successful()) {
                return [
                    'success' => true,
                    'external_id' => (string) ($response->json('id') ?: $item['id']),
                    'message' => 'Product synced to Google Merchant Center.',
                ];
            }

            return [
                'success' => false,
                'message' => $response->json('error.message') ?? 'Unknown Merchant Center API error.',
            ];
        } catch (\Throwable $e) {
            Log::error('Google syncProduct failed', [
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function deleteProduct(SalesChannelConnection $connection, Product $product, ?ProductVariant $variant = null): array
    {
        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAccessToken()) {
            return ['success' => true, 'message' => 'Not connected to Google; local unpublish only.'];
        }

        $merchantAccount = $connection->selectedAsset('merchant_account');
        $link = SalesChannelProductLink::query()
            ->where('connection_id', $connection->id)
            ->where('product_id', $product->id)
            ->when(
                $variant,
                fn ($query) => $query->where('product_variant_id', $variant->id),
            )
            ->first();

        $productId = $link?->external_id
            ?: ($this->mapper->toGoogleMerchantProduct($product, $variant)['id'] ?? null);

        if (! $merchantAccount || ! filled($productId)) {
            return ['success' => true, 'message' => 'No Merchant Center item to remove.'];
        }

        try {
            $token = $this->accessToken($connection);
            $response = $this->merchant->delete(
                $token,
                "{$merchantAccount->external_id}/products/" . rawurlencode((string) $productId),
            );

            if ($response->successful() || $response->status() === 404) {
                return [
                    'success' => true,
                    'message' => 'Product removed from Google Merchant Center.',
                ];
            }

            return [
                'success' => false,
                'message' => $response->json('error.message') ?? 'Failed to remove Merchant Center item.',
            ];
        } catch (\Throwable $e) {
            Log::error('Google deleteProduct failed', [
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function pushEvent(SalesChannelConnection $connection, array $event): array
    {
        $trackingConfig = $connection->trackingConfig;
        $measurementId = $trackingConfig?->pixel_id;
        $extra = $connection->credentials?->extra ?? [];
        $apiSecret = is_array($extra) ? ($extra['measurement_api_secret'] ?? null) : null;

        if (! $trackingConfig || ! $trackingConfig->capi_enabled || blank($measurementId) || blank($apiSecret)) {
            return ['success' => false, 'message' => 'Google server events need a Measurement ID and API secret.'];
        }

        $eventName = $this->mapEventName((string) ($event['event_name'] ?? 'purchase'));
        $custom = is_array($event['custom_data'] ?? null) ? $event['custom_data'] : [];

        $payload = [
            'client_id' => (string) ($event['event_id'] ?? uniqid('lamzya.', true)),
            'events' => [[
                'name' => $eventName,
                'params' => array_filter([
                    'currency' => $custom['currency'] ?? config('sales_channels.currency', 'EGP'),
                    'value' => $custom['value'] ?? null,
                    'transaction_id' => $custom['order_id'] ?? null,
                    'items' => $this->mapItems($custom),
                    'engagement_time_msec' => 1,
                ], fn ($value) => $value !== null),
            ]],
        ];

        try {
            $response = Http::timeout(20)->post(
                'https://www.google-analytics.com/mp/collect?' . http_build_query([
                    'measurement_id' => $measurementId,
                    'api_secret' => $apiSecret,
                ]),
                $payload,
            );

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'Event delivered to Google Measurement Protocol.',
                    'response' => ['status' => $response->status()],
                ];
            }

            return [
                'success' => false,
                'message' => 'Google Measurement Protocol rejected the event.',
                'response' => ['status' => $response->status(), 'body' => $response->body()],
            ];
        } catch (\Throwable $e) {
            Log::error('Google pushEvent failed', [
                'event_name' => $eventName,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function refreshAccessToken(SalesChannelConnection $connection): void
    {
        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAppCredentials() || blank($credential->refresh_token)) {
            $connection->update(['status' => SalesChannelConnectionStatus::AuthExpired]);

            throw new \RuntimeException('Google refresh token is missing. Please reconnect.');
        }

        $result = $this->oauth->refresh(
            $credential->app_id,
            $credential->app_secret,
            $credential->refresh_token,
        );

        $accessToken = $result['access_token'] ?? null;

        if (! $accessToken) {
            $connection->update(['status' => SalesChannelConnectionStatus::AuthExpired]);

            throw new \RuntimeException($result['error_description'] ?? 'Failed to refresh Google access token.');
        }

        EncryptedCredentials::update($connection, [
            'access_token' => $accessToken,
        ]);

        $connection->update([
            'token_expires_at' => now()->addSeconds((int) ($result['expires_in'] ?? 3600)),
            'status' => SalesChannelConnectionStatus::Connected,
        ]);
    }

    private function accessToken(SalesChannelConnection $connection): string
    {
        $connection->loadMissing('credentials');
        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAccessToken()) {
            throw new \RuntimeException('Not connected to Google.');
        }

        if ($connection->token_expires_at && $connection->token_expires_at->lte(now()->addMinute())) {
            $this->refreshAccessToken($connection);
            $connection->refresh()->load('credentials');
        }

        return (string) $connection->credentials?->access_token;
    }

    private function mapEventName(string $eventName): string
    {
        return match ($eventName) {
            'ViewContent', 'product_view' => 'view_item',
            'AddToCart', 'add_to_cart' => 'add_to_cart',
            'InitiateCheckout', 'begin_checkout' => 'begin_checkout',
            'Purchase', 'purchase', 'PageView' => $eventName === 'PageView' ? 'page_view' : 'purchase',
            default => strtolower($eventName),
        };
    }

    /**
     * @param  array<string, mixed>  $custom
     * @return list<array<string, mixed>>|null
     */
    private function mapItems(array $custom): ?array
    {
        $contents = $custom['contents'] ?? null;
        if (! is_array($contents) || $contents === []) {
            $ids = $custom['content_ids'] ?? null;
            if (! is_array($ids) || $ids === []) {
                return null;
            }

            return array_map(fn ($id) => ['item_id' => (string) $id], $ids);
        }

        return array_map(function ($row) {
            $row = is_array($row) ? $row : [];

            return array_filter([
                'item_id' => $row['id'] ?? null,
                'quantity' => $row['quantity'] ?? null,
                'price' => $row['item_price'] ?? null,
            ], fn ($value) => $value !== null);
        }, $contents);
    }

    private function buildRedirectUri(): string
    {
        return rtrim((string) config('sales_channels.oauth_redirect_base'), '/')
            . '/api/v1/admin/sales-channels/oauth/google/callback';
    }
}
