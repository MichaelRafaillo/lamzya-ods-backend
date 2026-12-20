<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Adapters\Meta;

use App\Enums\SalesChannelConnectionStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesChannelAsset;
use App\Models\SalesChannelConnection;
use App\Models\SalesChannelProductLink;
use App\Models\SalesChannelProductOverride;
use App\Services\SalesChannels\Catalog\ProductMapper;
use App\Services\SalesChannels\Contracts\SalesChannelAdapterInterface;
use App\Services\SalesChannels\OAuth\OAuthStateStore;
use App\Services\SalesChannels\Support\EncryptedCredentials;
use Illuminate\Support\Facades\Log;

class MetaAdapter implements SalesChannelAdapterInterface
{
    public function __construct(
        private readonly MetaGraphClient $graph,
        private readonly ProductMapper $mapper,
    ) {}

    public function providerKey(): string
    {
        return 'meta';
    }

    public function health(SalesChannelConnection $connection): array
    {
        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAppCredentials()) {
            return [
                'status' => 'requires_configuration',
                'message' => 'App credentials (App ID and App Secret) are required.',
            ];
        }

        if (! $credential->hasAccessToken()) {
            return [
                'status' => 'not_connected',
                'message' => 'OAuth connection has not been completed.',
            ];
        }

        if ($connection->token_expires_at && $connection->token_expires_at->isPast()) {
            return [
                'status' => 'auth_expired',
                'message' => 'Access token has expired. Please reconnect.',
            ];
        }

        try {
            $response = $this->graph->get($credential->access_token, 'me', ['fields' => 'id,name']);

            if ($response->successful()) {
                return [
                    'status' => 'connected',
                    'message' => 'Connected to Meta as ' . ($response->json('name') ?? 'unknown'),
                    'details' => ['user_id' => $response->json('id'), 'user_name' => $response->json('name')],
                ];
            }

            return [
                'status' => 'requires_attention',
                'message' => 'Token validation failed: ' . ($response->json('error.message') ?? 'unknown error'),
            ];
        } catch (\Throwable $e) {
            Log::warning('Meta health check failed', ['error' => $e->getMessage()]);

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
            throw new \RuntimeException('App ID and App Secret must be configured before connecting.');
        }

        $userId = (int) ($options['user_id'] ?? 0);
        if ($userId === 0) {
            throw new \RuntimeException('User context required for OAuth.');
        }

        $state = OAuthStateStore::create('meta', $userId);
        $version = (string) config('sales_channels.meta.graph_version', 'v21.0');
        $redirectUri = $this->buildRedirectUri();
        $scopes = implode(',', (array) config('sales_channels.meta.scopes', []));

        $connection->update(['status' => SalesChannelConnectionStatus::Connecting]);

        return "https://www.facebook.com/{$version}/dialog/oauth?"
            . http_build_query([
                'client_id' => $credential->app_id,
                'redirect_uri' => $redirectUri,
                'state' => $state,
                'scope' => $scopes,
                'response_type' => 'code',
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

        $redirectUri = $this->buildRedirectUri();

        // Exchange code for short-lived token
        $tokenData = $this->graph->exchangeCode(
            $credential->app_id,
            $credential->app_secret,
            $redirectUri,
            $code,
        );

        $shortToken = $tokenData['access_token'] ?? null;

        if (! $shortToken) {
            $error = $tokenData['error']['message'] ?? 'Failed to exchange authorization code.';
            $connection->update(['status' => SalesChannelConnectionStatus::RequiresAttention]);

            throw new \RuntimeException("Token exchange failed: {$error}");
        }

        // Exchange for long-lived token
        $longLivedData = $this->graph->exchangeForLongLived(
            $credential->app_id,
            $credential->app_secret,
            $shortToken,
        );

        $longToken = $longLivedData['access_token'] ?? $shortToken;
        $expiresIn = (int) ($longLivedData['expires_in'] ?? 5184000); // default ~60 days

        EncryptedCredentials::update($connection, [
            'access_token' => $longToken,
        ]);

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
                $this->graph->delete($credential->access_token, 'me/permissions');
            } catch (\Throwable $e) {
                Log::warning('Meta disconnect: failed to revoke permissions', ['error' => $e->getMessage()]);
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

        if (! $credential || ! $credential->hasAccessToken()) {
            throw new \RuntimeException('Not connected to Meta.');
        }

        $token = $credential->access_token;
        $assets = [];

        // Businesses
        try {
            foreach ($this->graph->getAllData($token, 'me/businesses', ['fields' => 'id,name', 'limit' => 100]) as $biz) {
                $assets[] = [
                    'type' => 'business',
                    'external_id' => (string) $biz['id'],
                    'name' => (string) ($biz['name'] ?? 'Business ' . $biz['id']),
                ];
            }
        } catch (\Throwable $e) {
            Log::info('Meta listAssets: businesses skipped', ['error' => $e->getMessage()]);
        }

        // Pages
        try {
            foreach ($this->graph->getAllData($token, 'me/accounts', ['fields' => 'id,name,category', 'limit' => 100]) as $page) {
                $assets[] = [
                    'type' => 'page',
                    'external_id' => (string) $page['id'],
                    'name' => (string) ($page['name'] ?? 'Page ' . $page['id']),
                    'meta' => ['category' => $page['category'] ?? null],
                ];
            }
        } catch (\Throwable $e) {
            Log::info('Meta listAssets: pages skipped', ['error' => $e->getMessage()]);
        }

        // Catalogs via businesses
        $businessIds = collect($assets)
            ->where('type', 'business')
            ->pluck('external_id');

        foreach ($businessIds as $bizId) {
            try {
                foreach ($this->graph->getAllData($token, "{$bizId}/owned_product_catalogs", ['fields' => 'id,name', 'limit' => 100]) as $catalog) {
                    $assets[] = [
                        'type' => 'catalog',
                        'external_id' => (string) $catalog['id'],
                        'name' => (string) ($catalog['name'] ?? 'Catalog ' . $catalog['id']),
                        'meta' => ['business_id' => $bizId],
                    ];
                }
            } catch (\Throwable $e) {
                Log::info('Meta listAssets: catalogs skipped', ['business' => $bizId, 'error' => $e->getMessage()]);
            }
        }

        // Pixels via ad accounts
        try {
            foreach ($this->graph->getAllData($token, 'me/adaccounts', ['fields' => 'id,name,account_id', 'limit' => 100]) as $adAccount) {
                $assets[] = [
                    'type' => 'ad_account',
                    'external_id' => (string) $adAccount['id'],
                    'name' => (string) ($adAccount['name'] ?? 'Ad Account ' . $adAccount['id']),
                    'meta' => ['account_id' => $adAccount['account_id'] ?? null],
                ];

                try {
                    foreach ($this->graph->getAllData($token, "{$adAccount['id']}/adspixels", ['fields' => 'id,name', 'limit' => 100]) as $pixel) {
                        $assets[] = [
                            'type' => 'pixel',
                            'external_id' => (string) $pixel['id'],
                            'name' => (string) ($pixel['name'] ?? 'Pixel ' . $pixel['id']),
                            'meta' => ['ad_account_id' => $adAccount['id']],
                        ];
                    }
                } catch (\Throwable $e) {
                    Log::info('Meta listAssets: pixels skipped', ['ad_account' => $adAccount['id'], 'error' => $e->getMessage()]);
                }
            }
        } catch (\Throwable $e) {
            Log::info('Meta listAssets: ad accounts skipped', ['error' => $e->getMessage()]);
        }

        return $assets;
    }

    public function selectAssets(SalesChannelConnection $connection, array $selections): void
    {
        // Deselect all existing assets for types we're updating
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

        // If a pixel was selected, update tracking config
        if (isset($selections['pixel'])) {
            $pixelId = is_array($selections['pixel']) ? $selections['pixel'][0] : $selections['pixel'];
            $connection->trackingConfig?->update(['pixel_id' => (string) $pixelId]);
        }
    }

    public function syncProduct(SalesChannelConnection $connection, Product $product, ?ProductVariant $variant = null): array
    {
        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAccessToken()) {
            return ['success' => false, 'message' => 'Not connected to Meta.'];
        }

        $catalogAsset = $connection->selectedAsset('catalog');

        if (! $catalogAsset) {
            return ['success' => false, 'message' => 'No catalog selected.'];
        }

        $override = SalesChannelProductOverride::query()
            ->where('connection_id', $connection->id)
            ->where('product_id', $product->id)
            ->first();

        $item = $this->mapper->toMetaCatalogItem($product, $variant, $override);
        $link = $this->findProductLink($connection, $product, $variant);
        $token = $credential->access_token;
        $catalogId = $catalogAsset->external_id;

        try {
            $externalId = $link?->external_id ?: $this->findCatalogProductId($token, $catalogId, (string) $item['retailer_id']);

            if (filled($externalId)) {
                $updatePayload = $item;
                unset($updatePayload['retailer_id']);

                $response = $this->graph->post($token, (string) $externalId, $updatePayload);

                if ($response->successful()) {
                    return [
                        'success' => true,
                        'external_id' => (string) ($response->json('id') ?: $externalId),
                        'message' => 'Product updated in Meta catalog.',
                    ];
                }

                if (! $this->isMissingProductError($response->json())) {
                    return [
                        'success' => false,
                        'message' => $response->json('error.message') ?? 'Unknown Meta API error.',
                    ];
                }
            }

            $response = $this->graph->post($token, "{$catalogId}/products", $item);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'external_id' => $response->json('id'),
                    'message' => 'Product synced to Meta catalog.',
                ];
            }

            $duplicateId = $this->findCatalogProductId($token, $catalogId, (string) $item['retailer_id']);
            if (filled($duplicateId)) {
                $updatePayload = $item;
                unset($updatePayload['retailer_id']);
                $updateResponse = $this->graph->post($token, $duplicateId, $updatePayload);

                if ($updateResponse->successful()) {
                    return [
                        'success' => true,
                        'external_id' => (string) ($updateResponse->json('id') ?: $duplicateId),
                        'message' => 'Product updated in Meta catalog.',
                    ];
                }
            }

            return [
                'success' => false,
                'message' => $response->json('error.message') ?? 'Unknown Meta API error.',
            ];
        } catch (\Throwable $e) {
            Log::error('Meta syncProduct failed', [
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
            return ['success' => true, 'message' => 'Not connected to Meta; local unpublish only.'];
        }

        $token = $credential->access_token;
        $link = $this->findProductLink($connection, $product, $variant);
        $catalogAsset = $connection->selectedAsset('catalog');
        $retailerId = $this->mapper->toMetaCatalogItem($product, $variant)['retailer_id'] ?? null;

        try {
            $externalId = $link?->external_id;

            if (! filled($externalId) && $catalogAsset && filled($retailerId)) {
                $externalId = $this->findCatalogProductId($token, $catalogAsset->external_id, (string) $retailerId);
            }

            if (! filled($externalId)) {
                return [
                    'success' => true,
                    'message' => 'No Meta catalog item to remove.',
                ];
            }

            $response = $this->graph->delete($token, (string) $externalId);

            if ($response->successful() || $this->isMissingProductError($response->json()) || $response->status() === 404) {
                return [
                    'success' => true,
                    'message' => 'Product removed from Meta catalog.',
                ];
            }

            return [
                'success' => false,
                'message' => $response->json('error.message') ?? 'Failed to remove Meta catalog item.',
            ];
        } catch (\Throwable $e) {
            Log::error('Meta deleteProduct failed', [
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function pushEvent(SalesChannelConnection $connection, array $event): array
    {
        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAccessToken()) {
            return ['success' => false, 'message' => 'Not connected to Meta.'];
        }

        $trackingConfig = $connection->trackingConfig;

        if (! $trackingConfig || ! $trackingConfig->capi_enabled || blank($trackingConfig->pixel_id)) {
            return ['success' => false, 'message' => 'CAPI not enabled or pixel not configured.'];
        }

        $pixelId = $trackingConfig->pixel_id;

        try {
            $response = $this->graph->post(
                $credential->access_token,
                "{$pixelId}/events",
                [
                    'data' => [$event],
                ],
            );

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'Event delivered to Meta CAPI.',
                    'response' => $response->json() ?? [],
                ];
            }

            return [
                'success' => false,
                'message' => $response->json('error.message') ?? 'Failed to deliver event.',
                'response' => $response->json() ?? [],
            ];
        } catch (\Throwable $e) {
            Log::error('Meta pushEvent failed', [
                'pixel_id' => $pixelId,
                'event_name' => $event['event_name'] ?? 'unknown',
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function findProductLink(
        SalesChannelConnection $connection,
        Product $product,
        ?ProductVariant $variant,
    ): ?SalesChannelProductLink {
        return SalesChannelProductLink::query()
            ->where('connection_id', $connection->id)
            ->where('product_id', $product->id)
            ->when(
                $variant,
                fn ($query) => $query->where('product_variant_id', $variant->id),
                fn ($query) => $query->whereNull('product_variant_id'),
            )
            ->first();
    }

    private function findCatalogProductId(string $token, string $catalogId, string $retailerId): ?string
    {
        if ($retailerId === '') {
            return null;
        }

        $rows = $this->graph->getAllData($token, "{$catalogId}/products", [
            'fields' => 'id,retailer_id',
            'limit' => 25,
            'filter' => json_encode(['retailer_id' => ['eq' => $retailerId]]),
        ], 3);

        foreach ($rows as $row) {
            if ((string) ($row['retailer_id'] ?? '') === $retailerId && filled($row['id'] ?? null)) {
                return (string) $row['id'];
            }
        }

        return isset($rows[0]['id']) ? (string) $rows[0]['id'] : null;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function isMissingProductError(?array $payload): bool
    {
        $code = (int) ($payload['error']['code'] ?? 0);
        $message = strtolower((string) ($payload['error']['message'] ?? ''));

        return $code === 100 && str_contains($message, 'does not exist')
            || str_contains($message, 'unsupported get request')
            || str_contains($message, 'does not exist');
    }

    private function buildRedirectUri(): string
    {
        return rtrim((string) config('sales_channels.oauth_redirect_base'), '/')
            . '/api/v1/admin/sales-channels/oauth/meta/callback';
    }
}
