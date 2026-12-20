<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesChannelConnection;
use App\Models\SalesChannelProductLink;
use App\Models\SalesChannelSyncItem;
use App\Models\SalesChannelSyncRun;
use App\Services\SalesChannels\ChannelManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncChannelProductJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        private readonly int $connectionId,
        private readonly int $productId,
        private readonly ?int $variantId = null,
        private readonly ?int $syncRunId = null,
    ) {}

    public function handle(ChannelManager $manager): void
    {
        $connection = SalesChannelConnection::query()
            ->with(['provider', 'credentials', 'assets'])
            ->find($this->connectionId);

        if (! $connection || ! $connection->provider) {
            Log::warning('SyncChannelProductJob: connection not found', ['connection_id' => $this->connectionId]);

            return;
        }

        $product = Product::query()
            ->with(['variants', 'images'])
            ->find($this->productId);

        if (! $product) {
            Log::warning('SyncChannelProductJob: product not found', ['product_id' => $this->productId]);

            return;
        }

        $variant = $this->variantId
            ? ProductVariant::query()->with('images')->find($this->variantId)
            : null;

        $link = SalesChannelProductLink::query()
            ->where('connection_id', $this->connectionId)
            ->where('product_id', $this->productId)
            ->when($this->variantId, fn ($q) => $q->where('product_variant_id', $this->variantId))
            ->first();

        if (! $link || ! $link->is_published) {
            return;
        }

        $adapter = $manager->adapter($connection->provider->key);

        try {
            $result = $adapter->syncProduct($connection, $product, $variant);

            $link->refresh();
            if (! $link->is_published) {
                return;
            }

            $link->update([
                'sync_status' => $result['success'] ? 'synced' : 'failed',
                'external_id' => $result['external_id'] ?? $link->external_id,
                'last_error' => $result['success'] ? null : ($result['message'] ?? 'Unknown error'),
                'last_synced_at' => $result['success'] ? now() : $link->last_synced_at,
            ]);

            $this->recordSyncItem($result);
        } catch (\Throwable $e) {
            Log::error('SyncChannelProductJob failed', [
                'connection_id' => $this->connectionId,
                'product_id' => $this->productId,
                'error' => $e->getMessage(),
            ]);

            $this->recordSyncItem(['success' => false, 'message' => $e->getMessage()]);

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function recordSyncItem(array $result): void
    {
        if (! $this->syncRunId) {
            return;
        }

        SalesChannelSyncItem::query()->create([
            'sync_run_id' => $this->syncRunId,
            'product_id' => $this->productId,
            'product_variant_id' => $this->variantId,
            'status' => $result['success'] ? 'succeeded' : 'failed',
            'message' => $result['message'] ?? null,
        ]);

        $field = $result['success'] ? 'succeeded' : 'failed';
        SalesChannelSyncRun::query()
            ->where('id', $this->syncRunId)
            ->increment($field);

        // Check if run is complete
        $run = SalesChannelSyncRun::find($this->syncRunId);
        if ($run && ($run->succeeded + $run->failed) >= $run->total) {
            $run->update([
                'status' => $run->failed > 0 ? 'completed_with_errors' : 'completed',
                'finished_at' => now(),
            ]);
        }
    }
}
