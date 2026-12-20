<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SalesChannels;

use App\Http\Controllers\Controller;
use App\Services\SalesChannels\ChannelManager;
use App\Services\SalesChannels\Support\EncryptedCredentials;
use Illuminate\Http\JsonResponse;

class SalesChannelController extends Controller
{
    public function __construct(
        private readonly ChannelManager $manager,
    ) {}

    /**
     * Hub view: all providers with connection summaries.
     */
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\SalesChannelConnection::class);

        return response()->json([
            'data' => $this->manager->listProviders(),
        ]);
    }

    /**
     * Show a single provider with detailed connection + asset info.
     */
    public function show(string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('view', $connection);
        $connection->load(['provider', 'credentials', 'assets', 'trackingConfig']);

        $adapter = $this->manager->adapter($providerKey);
        $health = $adapter->health($connection);

        return response()->json([
            'data' => [
                'provider' => [
                    'key' => $connection->provider->key,
                    'label' => $connection->provider->label,
                    'description' => $connection->provider->description,
                    'capabilities' => $connection->provider->capabilities,
                ],
                'connection' => [
                    'id' => $connection->id,
                    'status' => $connection->status?->value,
                    'status_label' => $connection->status?->label(),
                    'connected_at' => $connection->connected_at?->toIso8601String(),
                    'last_sync_at' => $connection->last_sync_at?->toIso8601String(),
                    'token_expires_at' => $connection->token_expires_at?->toIso8601String(),
                ],
                'credentials' => EncryptedCredentials::masked($connection),
                'health' => $health,
                'assets' => $connection->assets->map(fn ($asset) => [
                    'id' => $asset->id,
                    'type' => $asset->type,
                    'external_id' => $asset->external_id,
                    'name' => $asset->name,
                    'is_selected' => $asset->is_selected,
                ])->values()->all(),
                'tracking' => $connection->trackingConfig ? [
                    'pixel_enabled' => $connection->trackingConfig->pixel_enabled,
                    'capi_enabled' => $connection->trackingConfig->capi_enabled,
                    'pixel_id' => $connection->trackingConfig->pixel_id,
                    'respect_consent' => $connection->trackingConfig->respect_consent,
                    'event_toggles' => $connection->trackingConfig->event_toggles,
                ] : null,
            ],
        ]);
    }
}
