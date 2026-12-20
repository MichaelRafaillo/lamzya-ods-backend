<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Models\SalesChannelConnection;
use App\Models\SalesChannelProvider;
use Illuminate\Http\JsonResponse;

class StorefrontPixelController extends Controller
{
    /**
     * Public endpoint returning Meta pixel config for storefront (no secrets).
     */
    public function metaPixel(): JsonResponse
    {
        $provider = SalesChannelProvider::query()->where('key', 'meta')->first();

        if (! $provider) {
            return response()->json(['data' => null]);
        }

        $connection = SalesChannelConnection::query()
            ->where('provider_id', $provider->id)
            ->where('status', 'connected')
            ->with('trackingConfig')
            ->first();

        if (! $connection || ! $connection->trackingConfig) {
            return response()->json(['data' => null]);
        }

        $config = $connection->trackingConfig;

        if (! $config->pixel_enabled || blank($config->pixel_id)) {
            return response()->json(['data' => null]);
        }

        return response()->json([
            'data' => [
                'pixel_id' => $config->pixel_id,
                'pixel_enabled' => $config->pixel_enabled,
                'respect_consent' => $config->respect_consent,
                'event_toggles' => $config->event_toggles,
            ],
        ]);
    }

    /**
     * Public endpoint returning Google tag config for the storefront (no secrets).
     */
    public function googleTag(): JsonResponse
    {
        $provider = SalesChannelProvider::query()->where('key', 'google')->first();

        if (! $provider) {
            return response()->json(['data' => null]);
        }

        $connection = SalesChannelConnection::query()
            ->where('provider_id', $provider->id)
            ->where('status', 'connected')
            ->with('trackingConfig')
            ->first();

        if (! $connection || ! $connection->trackingConfig) {
            return response()->json(['data' => null]);
        }

        $config = $connection->trackingConfig;

        if (! $config->pixel_enabled || blank($config->pixel_id)) {
            return response()->json(['data' => null]);
        }

        return response()->json([
            'data' => [
                'measurement_id' => $config->pixel_id,
                'pixel_enabled' => $config->pixel_enabled,
                'respect_consent' => $config->respect_consent,
                'event_toggles' => $config->event_toggles,
            ],
        ]);
    }

    /**
     * Public endpoint returning TikTok Pixel config for the storefront (no secrets).
     */
    public function tiktokPixel(): JsonResponse
    {
        $provider = SalesChannelProvider::query()->where('key', 'tiktok')->first();

        if (! $provider) {
            return response()->json(['data' => null]);
        }

        $connection = SalesChannelConnection::query()
            ->where('provider_id', $provider->id)
            ->where('status', 'connected')
            ->with('trackingConfig')
            ->first();

        if (! $connection || ! $connection->trackingConfig) {
            return response()->json(['data' => null]);
        }

        $config = $connection->trackingConfig;

        if (! $config->pixel_enabled || blank($config->pixel_id)) {
            return response()->json(['data' => null]);
        }

        return response()->json([
            'data' => [
                'pixel_id' => $config->pixel_id,
                'pixel_enabled' => $config->pixel_enabled,
                'respect_consent' => $config->respect_consent,
                'event_toggles' => $config->event_toggles,
            ],
        ]);
    }
}
