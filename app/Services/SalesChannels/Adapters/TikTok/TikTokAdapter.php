<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Adapters\TikTok;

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
use Illuminate\Support\Facades\Log;

class TikTokAdapter implements SalesChannelAdapterInterface
{
    public function __construct(
        private readonly TikTokOAuthClient $oauth,
        private readonly TikTokApiClient $api,
        private readonly ProductMapper $mapper,
    ) {}

    public function providerKey(): string
    {
        return 'tiktok';
    }

    public function health(SalesChannelConnection $connection): array
    {
        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAppCredentials()) {
            return [
                'status' => 'requires_configuration',
                'message' => 'TikTok App ID and App Secret are required.',
            ];
        }

        if (! $credential->hasAccessToken()) {
            return [
                'status' => 'not_connected',
                'message' => 'OAuth connection has not been completed.',
            ];
        }

        try {
            $advertisers = $this->oauth->authorizedAdvertisers(
                $credential->access_token,
                $credential->app_id,
                $credential->app_secret,
            );

            if ($advertisers !== []) {
                $first = $advertisers[0];

                return [
                    'status' => 'connected',
                    'message' => 'Connected to TikTok as ' . ($first['advertiser_name'] ?? $first['advertiser_id'] ?? 'advertiser'),
                    'details' => [
                        'advertiser_id' => $first['advertiser_id'] ?? null,
                        'advertiser_count' => count($advertisers),
                    ],
                ];
            }

            $bcResponse = $this->api->get($credential->access_token, 'bc/get/', [
                'page' => 1,
                'page_size' => 1,
            ]);

            if ($this->api->ok($bcResponse)) {
                return [
                    'status' => 'connected',
                    'message' => 'Connected to TikTok for Business.',
                ];
            }

            return [
                'status' => 'requires_attention',
                'message' => 'TikTok token validation failed.',
            ];
        } catch (\Throwable $e) {
            Log::warning('TikTok health check failed', ['error' => $e->getMessage()]);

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
            throw new \RuntimeException('TikTok App ID and App Secret must be configured before connecting.');
        }

        $userId = (int) ($options['user_id'] ?? 0);
        if ($userId === 0) {
            throw new \RuntimeException('User context required for OAuth.');
        }

        $state = OAuthStateStore::create('tiktok', $userId);
        $connection->update(['status' => SalesChannelConnectionStatus::Connecting]);

        return 'https://business-api.tiktok.com/portal/auth?' . http_build_query([
            'app_id' => $credential->app_id,
            'state' => $state,
            'redirect_uri' => $this->buildRedirectUri(),
        ]);
    }

    public function handleOAuthCallback(SalesChannelConnection $connection, array $params): void
    {
        $authCode = (string) ($params['auth_code'] ?? $params['code'] ?? '');

        if ($authCode === '') {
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
            $authCode,
        );

        $accessToken = $tokenData['data']['access_token'] ?? $tokenData['access_token'] ?? null;
        $ok = (int) ($tokenData['code'] ?? -1) === 0;

        if (! $ok || ! is_string($accessToken) || $accessToken === '') {
            $error = $tokenData['message'] ?? 'Failed to exchange authorization code.';
            $connection->update(['status' => SalesChannelConnectionStatus::RequiresAttention]);

            throw new \RuntimeException("Token exchange failed: {$error}");
        }

        $extra = $credential->extra ?? [];
        $advertiserIds = $tokenData['data']['advertiser_ids'] ?? $tokenData['advertiser_ids'] ?? [];
        if (is_array($advertiserIds) && $advertiserIds !== []) {
            $extra['advertiser_ids'] = array_values(array_map('strval', $advertiserIds));
        }

        EncryptedCredentials::update($connection, [
            'access_token' => $accessToken,
            'extra' => $extra,
        ]);

        $connection->update([
            'status' => SalesChannelConnectionStatus::Connected,
            'connected_at' => now(),
            'token_expires_at' => null,
        ]);
    }

    public function disconnect(SalesChannelConnection $connection): void
    {
        $credential = $connection->credentials;

        if ($credential && $credential->hasAccessToken() && $credential->hasAppCredentials()) {
            try {
                $this->oauth->revoke(
                    $credential->app_id,
                    $credential->app_secret,
                    $credential->access_token,
                );
            } catch (\Throwable $e) {
                Log::warning('TikTok disconnect: failed to revoke token', ['error' => $e->getMessage()]);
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
        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAccessToken() || ! $credential->hasAppCredentials()) {
            throw new \RuntimeException('Not connected to TikTok.');
        }

        $token = $credential->access_token;
        $assets = [];
        $seenPixels = [];

        try {
            foreach ($this->api->getAll($token, 'bc/get/', [], 'list', 50) as $row) {
                $info = is_array($row['bc_info'] ?? null) ? $row['bc_info'] : $row;
                $bcId = (string) ($info['bc_id'] ?? '');
                if ($bcId === '') {
                    continue;
                }

                $assets[] = [
                    'type' => 'business',
                    'external_id' => $bcId,
                    'name' => (string) ($info['name'] ?? 'Business Center ' . $bcId),
                    'meta' => [
                        'company' => $info['company'] ?? null,
                        'currency' => $info['currency'] ?? null,
                    ],
                ];

                try {
                    foreach ($this->api->getAll($token, 'catalog/get/', ['bc_id' => $bcId], 'list', 100) as $catalog) {
                        $catalogId = (string) ($catalog['catalog_id'] ?? '');
                        if ($catalogId === '') {
                            continue;
                        }

                        $assets[] = [
                            'type' => 'catalog',
                            'external_id' => $catalogId,
                            'name' => (string) ($catalog['catalog_name'] ?? 'Catalog ' . $catalogId),
                            'meta' => [
                                'bc_id' => (string) ($catalog['bc_info']['bc_id'] ?? $bcId),
                                'catalog_type' => $catalog['catalog_type'] ?? null,
                                'currency' => $catalog['catalog_conf']['currency'] ?? null,
                                'country' => $catalog['catalog_conf']['country'] ?? null,
                            ],
                        ];
                    }
                } catch (\Throwable $e) {
                    Log::info('TikTok listAssets: catalogs skipped', [
                        'bc_id' => $bcId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::info('TikTok listAssets: business centers skipped', ['error' => $e->getMessage()]);
        }

        $advertisers = $this->oauth->authorizedAdvertisers(
            $token,
            $credential->app_id,
            $credential->app_secret,
        );

        foreach ($advertisers as $advertiser) {
            $advertiserId = (string) ($advertiser['advertiser_id'] ?? '');
            if ($advertiserId === '') {
                continue;
            }

            $assets[] = [
                'type' => 'ad_account',
                'external_id' => $advertiserId,
                'name' => (string) ($advertiser['advertiser_name'] ?? 'Ad account ' . $advertiserId),
            ];

            try {
                foreach ($this->api->getAll($token, 'pixel/list/', ['advertiser_id' => $advertiserId], 'pixels', 20) as $pixel) {
                    $pixelCode = (string) ($pixel['pixel_code'] ?? $pixel['pixel_id'] ?? '');
                    if ($pixelCode === '' || isset($seenPixels[$pixelCode])) {
                        continue;
                    }

                    $seenPixels[$pixelCode] = true;
                    $assets[] = [
                        'type' => 'pixel',
                        'external_id' => $pixelCode,
                        'name' => (string) ($pixel['pixel_name'] ?? 'Pixel ' . $pixelCode),
                        'meta' => [
                            'pixel_id' => $pixel['pixel_id'] ?? null,
                            'advertiser_id' => $advertiserId,
                        ],
                    ];
                }
            } catch (\Throwable $e) {
                Log::info('TikTok listAssets: pixels skipped', [
                    'advertiser_id' => $advertiserId,
                    'error' => $e->getMessage(),
                ]);
            }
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

        if (isset($selections['pixel'])) {
            $pixelId = is_array($selections['pixel']) ? $selections['pixel'][0] : $selections['pixel'];
            $connection->trackingConfig?->update(['pixel_id' => (string) $pixelId]);
        }
    }

    public function syncProduct(SalesChannelConnection $connection, Product $product, ?ProductVariant $variant = null): array
    {
        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAccessToken()) {
            return ['success' => false, 'message' => 'Not connected to TikTok.'];
        }

        $catalog = $connection->selectedAsset('catalog');
        if (! $catalog) {
            return ['success' => false, 'message' => 'No TikTok catalog selected.'];
        }

        $bcId = $this->resolveBusinessCenterId($connection, $catalog->meta ?? []);
        if ($bcId === '') {
            return ['success' => false, 'message' => 'No TikTok Business Center selected for the catalog.'];
        }

        $override = SalesChannelProductOverride::query()
            ->where('connection_id', $connection->id)
            ->where('product_id', $product->id)
            ->first();

        $item = $this->mapper->toTikTokCatalogProduct($product, $variant, $override);

        if (blank($item['image_url'] ?? null)) {
            return ['success' => false, 'message' => 'TikTok catalog products require a product image.'];
        }

        try {
            $response = $this->api->post($credential->access_token, 'catalog/product/upload/', [
                'bc_id' => $bcId,
                'catalog_id' => $catalog->external_id,
                'products' => [$item],
            ]);

            if ($this->api->ok($response)) {
                return [
                    'success' => true,
                    'external_id' => (string) $item['sku_id'],
                    'message' => 'Product synced to TikTok catalog.',
                ];
            }

            return [
                'success' => false,
                'message' => $this->api->errorMessage($response, 'Unknown TikTok catalog API error.'),
            ];
        } catch (\Throwable $e) {
            Log::error('TikTok syncProduct failed', [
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
            return ['success' => true, 'message' => 'Not connected to TikTok; local unpublish only.'];
        }

        $catalog = $connection->selectedAsset('catalog');
        $link = SalesChannelProductLink::query()
            ->where('connection_id', $connection->id)
            ->where('product_id', $product->id)
            ->when(
                $variant,
                fn ($query) => $query->where('product_variant_id', $variant->id),
            )
            ->first();

        $skuId = $link?->external_id
            ?: ($this->mapper->toTikTokCatalogProduct($product, $variant)['sku_id'] ?? null);

        if (! $catalog || ! filled($skuId)) {
            return ['success' => true, 'message' => 'No TikTok catalog item to remove.'];
        }

        $bcId = $this->resolveBusinessCenterId($connection, $catalog->meta ?? []);
        if ($bcId === '') {
            return ['success' => true, 'message' => 'No TikTok Business Center available; local unpublish only.'];
        }

        try {
            $response = $this->api->post($credential->access_token, 'catalog/product/delete/', [
                'bc_id' => $bcId,
                'catalog_id' => $catalog->external_id,
                'sku_ids' => [(string) $skuId],
            ]);

            if ($this->api->ok($response)) {
                return [
                    'success' => true,
                    'message' => 'Product removed from TikTok catalog.',
                ];
            }

            return [
                'success' => false,
                'message' => $this->api->errorMessage($response, 'Failed to remove TikTok catalog item.'),
            ];
        } catch (\Throwable $e) {
            Log::error('TikTok deleteProduct failed', [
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
        $pixelCode = $trackingConfig?->pixel_id
            ?: $connection->selectedAsset('pixel')?->external_id;

        if (! $trackingConfig || ! $trackingConfig->capi_enabled || blank($pixelCode)) {
            return ['success' => false, 'message' => 'TikTok Events API needs a Pixel code and server events enabled.'];
        }

        $credential = $connection->credentials;
        if (! $credential || ! $credential->hasAccessToken()) {
            return ['success' => false, 'message' => 'Not connected to TikTok.'];
        }

        $eventName = $this->mapEventName((string) ($event['event_name'] ?? 'Purchase'));
        $custom = is_array($event['custom_data'] ?? null) ? $event['custom_data'] : [];
        $userData = is_array($event['user_data'] ?? null) ? $event['user_data'] : [];

        $payload = [
            'pixel_code' => (string) $pixelCode,
            'event' => $eventName,
            'event_id' => (string) ($event['event_id'] ?? uniqid('lamzya.', true)),
            'timestamp' => now()->toIso8601String(),
            'context' => array_filter([
                'page' => array_filter([
                    'url' => $event['event_source_url'] ?? config('sales_channels.storefront_url'),
                ]),
                'user' => array_filter([
                    'email' => $this->firstHash($userData['em'] ?? $userData['email'] ?? null),
                    'phone_number' => $this->firstHash($userData['ph'] ?? $userData['phone'] ?? null),
                    'ttp' => $userData['ttp'] ?? null,
                ]),
                'ip' => $userData['client_ip_address'] ?? null,
                'user_agent' => $userData['client_user_agent'] ?? null,
            ], fn ($value) => $value !== null && $value !== []),
            'properties' => array_filter([
                'content_type' => $custom['content_type'] ?? 'product',
                'contents' => $this->mapContents($custom),
                'currency' => $custom['currency'] ?? config('sales_channels.currency', 'EGP'),
                'value' => $custom['value'] ?? null,
            ], fn ($value) => $value !== null),
        ];

        try {
            $response = $this->api->post($credential->access_token, 'pixel/track/', $payload);

            if ($this->api->ok($response)) {
                return [
                    'success' => true,
                    'message' => 'Event delivered to TikTok Events API.',
                    'response' => ['code' => $response->json('code'), 'request_id' => $response->json('request_id')],
                ];
            }

            return [
                'success' => false,
                'message' => $this->api->errorMessage($response, 'TikTok Events API rejected the event.'),
                'response' => ['code' => $response->json('code'), 'message' => $response->json('message')],
            ];
        } catch (\Throwable $e) {
            Log::error('TikTok pushEvent failed', [
                'event_name' => $eventName,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $catalogMeta
     */
    private function resolveBusinessCenterId(SalesChannelConnection $connection, array $catalogMeta): string
    {
        $fromCatalog = (string) ($catalogMeta['bc_id'] ?? '');
        if ($fromCatalog !== '') {
            return $fromCatalog;
        }

        return (string) ($connection->selectedAsset('business')?->external_id ?? '');
    }

    private function mapEventName(string $eventName): string
    {
        return match ($eventName) {
            'ViewContent', 'product_view', 'view_item' => 'ViewContent',
            'AddToCart', 'add_to_cart' => 'AddToCart',
            'InitiateCheckout', 'begin_checkout' => 'InitiateCheckout',
            'Purchase', 'purchase' => 'Purchase',
            'PageView', 'page_view' => 'ViewContent',
            default => $eventName,
        };
    }

    /**
     * @param  array<string, mixed>  $custom
     * @return list<array<string, mixed>>|null
     */
    private function mapContents(array $custom): ?array
    {
        $contents = $custom['contents'] ?? null;
        if (is_array($contents) && $contents !== []) {
            return array_map(function ($row) {
                $row = is_array($row) ? $row : [];

                return array_filter([
                    'content_id' => $row['id'] ?? $row['content_id'] ?? null,
                    'quantity' => $row['quantity'] ?? null,
                    'price' => $row['item_price'] ?? $row['price'] ?? null,
                ], fn ($value) => $value !== null);
            }, $contents);
        }

        $ids = $custom['content_ids'] ?? null;
        if (! is_array($ids) || $ids === []) {
            return null;
        }

        return array_map(fn ($id) => ['content_id' => (string) $id], $ids);
    }

    private function firstHash(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value[0] ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function buildRedirectUri(): string
    {
        return rtrim((string) config('sales_channels.oauth_redirect_base'), '/')
            . '/api/v1/admin/sales-channels/oauth/tiktok/callback';
    }
}
