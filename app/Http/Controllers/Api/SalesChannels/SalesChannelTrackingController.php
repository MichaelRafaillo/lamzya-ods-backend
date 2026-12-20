<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SalesChannels;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalesChannels\TestEventRequest;
use App\Http\Requests\SalesChannels\UpdateTrackingRequest;
use App\Services\SalesChannels\ChannelManager;
use App\Services\SalesChannels\Support\EncryptedCredentials;
use Illuminate\Http\JsonResponse;

class SalesChannelTrackingController extends Controller
{
    public function __construct(
        private readonly ChannelManager $manager,
    ) {}

    /**
     * Get tracking configuration for a channel.
     */
    public function show(string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('view', $connection);
        $connection->load(['trackingConfig', 'credentials']);
        $config = $connection->trackingConfig;

        return response()->json([
            'data' => $config ? [
                'pixel_enabled' => $config->pixel_enabled,
                'capi_enabled' => $config->capi_enabled,
                'pixel_id' => $config->pixel_id,
                'respect_consent' => $config->respect_consent,
                'event_toggles' => $config->event_toggles,
                'has_api_secret' => filled($connection->credentials?->extra['measurement_api_secret'] ?? null),
            ] : null,
        ]);
    }

    /**
     * Update tracking configuration for a channel.
     */
    public function update(UpdateTrackingRequest $request, string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('manageTracking', $connection);
        $config = $connection->trackingConfig;

        if (! $config) {
            return response()->json([
                'message' => 'Tracking configuration not found for this channel.',
            ], 404);
        }

        $validated = $request->validated();
        $apiSecret = $validated['api_secret'] ?? null;
        unset($validated['api_secret']);

        $config->update($validated);

        if (filled($apiSecret)) {
            $connection->load('credentials');
            $extra = $connection->credentials?->extra ?? [];
            $extra['measurement_api_secret'] = $apiSecret;
            EncryptedCredentials::update($connection, ['extra' => $extra]);
        }

        $connection->load('credentials');

        return response()->json([
            'message' => 'Tracking configuration updated.',
            'data' => [
                'pixel_enabled' => $config->pixel_enabled,
                'capi_enabled' => $config->capi_enabled,
                'pixel_id' => $config->pixel_id,
                'respect_consent' => $config->respect_consent,
                'event_toggles' => $config->event_toggles,
                'has_api_secret' => filled($connection->credentials?->extra['measurement_api_secret'] ?? null),
            ],
        ]);
    }

    /**
     * Send a test event to the channel.
     */
    public function testEvent(TestEventRequest $request, string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('manageTracking', $connection);
        $adapter = $this->manager->adapter($providerKey);

        $event = [
            'event_name' => $request->validated('event_name') ?: match ($providerKey) {
                'google' => 'purchase',
                'tiktok' => 'ViewContent',
                default => 'PageView',
            },
            'event_time' => now()->unix(),
            'action_source' => 'website',
            'event_source_url' => config('sales_channels.storefront_url'),
            'custom_data' => [
                'currency' => config('sales_channels.currency', 'EGP'),
                'value' => 0,
            ],
            'user_data' => [
                'client_ip_address' => $request->ip(),
                'client_user_agent' => $request->userAgent(),
            ],
        ];

        if ($request->validated('test_code')) {
            $event['test_event_code'] = $request->validated('test_code');
        }

        $result = $adapter->pushEvent($connection, $event);

        return response()->json([
            'message' => $result['success'] ? 'Test event sent successfully.' : 'Test event failed.',
            'data' => $result,
        ], $result['success'] ? 200 : 422);
    }
}
