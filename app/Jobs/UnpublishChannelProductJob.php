<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesChannelConnection;
use App\Models\SalesChannelProductLink;
use App\Services\SalesChannels\ChannelManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class UnpublishChannelProductJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        private readonly int $connectionId,
        private readonly int $productId,
        private readonly ?int $variantId = null,
    ) {}

    public function handle(ChannelManager $manager): void
    {
        $connection = SalesChannelConnection::query()
            ->with(['provider', 'credentials', 'assets'])
            ->find($this->connectionId);

        if (! $connection || ! $connection->provider) {
            Log::warning('UnpublishChannelProductJob: connection not found', ['connection_id' => $this->connectionId]);

            return;
        }

        $link = SalesChannelProductLink::query()
            ->where('connection_id', $this->connectionId)
            ->where('product_id', $this->productId)
            ->when(
                $this->variantId,
                fn ($query) => $query->where('product_variant_id', $this->variantId),
                fn ($query) => $query->whereNull('product_variant_id'),
            )
            ->first();

        if ($link && $link->is_published) {
            return;
        }

        $product = Product::query()
            ->with(['variants', 'images'])
            ->find($this->productId);

        if (! $product) {
            $link?->update([
                'sync_status' => 'unpublished',
                'external_id' => null,
                'last_error' => null,
            ]);

            return;
        }

        $variant = $this->variantId
            ? ProductVariant::query()->with('images')->find($this->variantId)
            : null;

        $adapter = $manager->adapter($connection->provider->key);

        try {
            $result = $adapter->deleteProduct($connection, $product, $variant);

            if ($link) {
                $link->update([
                    'sync_status' => $result['success'] ? 'unpublished' : 'unpublish_failed',
                    'external_id' => $result['success'] ? null : $link->external_id,
                    'last_error' => $result['success'] ? null : ($result['message'] ?? 'Unknown error'),
                ]);
            }

            if (! $result['success']) {
                throw new \RuntimeException($result['message'] ?? 'Failed to unpublish channel product.');
            }
        } catch (\Throwable $e) {
            Log::error('UnpublishChannelProductJob failed', [
                'connection_id' => $this->connectionId,
                'product_id' => $this->productId,
                'error' => $e->getMessage(),
            ]);

            $link?->update([
                'sync_status' => 'unpublish_failed',
                'last_error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
