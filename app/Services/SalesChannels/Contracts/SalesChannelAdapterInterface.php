<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Contracts;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesChannelConnection;

interface SalesChannelAdapterInterface
{
    public function providerKey(): string;

    /**
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function health(SalesChannelConnection $connection): array;

    /**
     * Start OAuth flow or return configuration instructions.
     *
     * @param  array<string, mixed>  $options
     * @return string OAuth redirect URL
     */
    public function connect(SalesChannelConnection $connection, array $options = []): string;

    /**
     * Handle the OAuth callback, exchange code for tokens, store credentials.
     *
     * @param  array<string, mixed>  $params  Query parameters from the callback
     */
    public function handleOAuthCallback(SalesChannelConnection $connection, array $params): void;

    public function disconnect(SalesChannelConnection $connection): void;

    /**
     * List available remote assets (pages, catalogs, pixels, ad accounts, etc.).
     *
     * @return array<int, array{type: string, external_id: string, name: string, meta?: array<string, mixed>}>
     */
    public function listAssets(SalesChannelConnection $connection): array;

    /**
     * Save asset selections (catalog, pixel, page, etc.).
     *
     * @param  array<string, string|list<string>>  $selections  ['catalog' => 'id', 'pixel' => 'id', ...]
     */
    public function selectAssets(SalesChannelConnection $connection, array $selections): void;

    /**
     * Push a single product/variant to the channel catalog.
     *
     * @return array{success: bool, external_id?: string, message?: string}
     */
    public function syncProduct(SalesChannelConnection $connection, Product $product, ?ProductVariant $variant = null): array;

    /**
     * Remove a product/variant from the channel catalog.
     *
     * @return array{success: bool, message?: string}
     */
    public function deleteProduct(SalesChannelConnection $connection, Product $product, ?ProductVariant $variant = null): array;

    /**
     * Push a server-side event (CAPI / Conversions API).
     *
     * @param  array<string, mixed>  $event
     * @return array{success: bool, message?: string, response?: array<string, mixed>}
     */
    public function pushEvent(SalesChannelConnection $connection, array $event): array;
}
