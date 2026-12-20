<?php

declare(strict_types=1);

namespace App\Services\SalesChannels;

use App\Enums\SalesChannelConnectionStatus;
use App\Models\SalesChannelConnection;
use App\Models\SalesChannelProvider;
use App\Services\SalesChannels\Adapters\Google\GoogleAdapter;
use App\Services\SalesChannels\Adapters\Meta\MetaAdapter;
use App\Services\SalesChannels\Adapters\TikTok\TikTokAdapter;
use App\Services\SalesChannels\Contracts\SalesChannelAdapterInterface;
use InvalidArgumentException;

class ChannelManager
{
    /** @var array<string, SalesChannelAdapterInterface> */
    private array $adapters = [];

    public function __construct(
        private readonly MetaAdapter $meta,
        private readonly GoogleAdapter $google,
        private readonly TikTokAdapter $tiktok,
    ) {
        $this->adapters = [
            'meta' => $this->meta,
            'google' => $this->google,
            'tiktok' => $this->tiktok,
        ];
    }

    public function adapter(string $providerKey): SalesChannelAdapterInterface
    {
        if (! isset($this->adapters[$providerKey])) {
            throw new InvalidArgumentException("No adapter registered for provider: {$providerKey}");
        }

        return $this->adapters[$providerKey];
    }

    /**
     * Resolve the connection for a provider key, creating one if it doesn't exist.
     */
    public function ensureConnection(string $providerKey): SalesChannelConnection
    {
        $provider = SalesChannelProvider::query()
            ->where('key', $providerKey)
            ->where('is_active', true)
            ->firstOrFail();

        /** @var SalesChannelConnection */
        return SalesChannelConnection::query()->firstOrCreate(
            ['provider_id' => $provider->id],
            ['status' => SalesChannelConnectionStatus::NotConnected],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listProviders(): array
    {
        $providers = SalesChannelProvider::query()
            ->where('is_active', true)
            ->with(['connection.credentials'])
            ->orderBy('id')
            ->get();

        return $providers->map(function (SalesChannelProvider $provider): array {
            $connection = $provider->connection;

            return [
                'key' => $provider->key,
                'label' => $provider->label,
                'description' => $provider->description,
                'capabilities' => $provider->capabilities,
                'connection' => $connection ? [
                    'id' => $connection->id,
                    'status' => $connection->status?->value,
                    'status_label' => $connection->status?->label(),
                    'connected_at' => $connection->connected_at?->toIso8601String(),
                    'last_sync_at' => $connection->last_sync_at?->toIso8601String(),
                    'has_credentials' => $connection->credentials?->hasAppCredentials() ?? false,
                    'has_token' => $connection->credentials?->hasAccessToken() ?? false,
                ] : null,
            ];
        })->all();
    }
}
