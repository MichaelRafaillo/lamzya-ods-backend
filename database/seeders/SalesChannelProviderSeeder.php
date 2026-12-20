<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\SalesChannelConnection;
use App\Models\SalesChannelProvider;
use App\Models\SalesChannelTrackingConfig;
use Illuminate\Database\Seeder;

class SalesChannelProviderSeeder extends Seeder
{
    public function run(): void
    {
        $providers = [
            [
                'key' => 'meta',
                'label' => 'Meta',
                'description' => 'Facebook & Instagram catalog, Pixel, and Conversions API.',
                'capabilities' => [
                    'oauth' => true,
                    'catalog_sync' => true,
                    'pixel' => true,
                    'server_events' => true,
                    'campaigns' => false,
                ],
            ],
            [
                'key' => 'google',
                'label' => 'Google & YouTube',
                'description' => 'Merchant Center catalog for Google Shopping and YouTube Shopping, plus Google tag events.',
                'capabilities' => [
                    'oauth' => true,
                    'catalog_sync' => true,
                    'pixel' => true,
                    'server_events' => true,
                    'campaigns' => false,
                ],
            ],
            [
                'key' => 'tiktok',
                'label' => 'TikTok',
                'description' => 'TikTok for Business catalog, Pixel, and Events API.',
                'capabilities' => [
                    'oauth' => true,
                    'catalog_sync' => true,
                    'pixel' => true,
                    'server_events' => true,
                    'campaigns' => false,
                ],
            ],
        ];

        foreach ($providers as $definition) {
            /** @var SalesChannelProvider $provider */
            $provider = SalesChannelProvider::query()->updateOrCreate(
                ['key' => $definition['key']],
                [
                    'label' => $definition['label'],
                    'description' => $definition['description'],
                    'capabilities' => $definition['capabilities'],
                    'is_active' => true,
                ],
            );

            $connection = SalesChannelConnection::query()->firstOrCreate(
                ['provider_id' => $provider->id],
                ['status' => 'not_connected'],
            );

            SalesChannelTrackingConfig::query()->firstOrCreate(
                ['connection_id' => $connection->id],
                [
                    'pixel_enabled' => false,
                    'capi_enabled' => false,
                    'event_toggles' => [
                        'product_viewed' => true,
                        'product_added_to_cart' => true,
                        'checkout_started' => true,
                        'order_confirmed' => true,
                    ],
                ],
            );
        }
    }
}
