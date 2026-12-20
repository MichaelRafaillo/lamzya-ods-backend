<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Catalog;

use App\Jobs\SyncChannelProductJob;
use App\Jobs\UnpublishChannelProductJob;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesChannelConnection;
use App\Models\SalesChannelProductLink;
use App\Models\SalesChannelProductOverride;
use Illuminate\Support\Facades\DB;

class ProductPublishService
{
    /**
     * Publish a product (and optionally a specific variant) to a channel.
     */
    public function publish(SalesChannelConnection $connection, Product $product, ?ProductVariant $variant = null): SalesChannelProductLink
    {
        $link = SalesChannelProductLink::query()->updateOrCreate(
            [
                'connection_id' => $connection->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
            ],
            [
                'is_published' => true,
                'sync_status' => 'pending',
            ],
        );

        SyncChannelProductJob::dispatch($connection->id, $product->id, $variant?->id)
            ->afterCommit();

        return $link;
    }

    /**
     * Unpublish a product link from a channel.
     */
    public function unpublish(SalesChannelConnection $connection, Product $product, ?ProductVariant $variant = null): void
    {
        $links = SalesChannelProductLink::query()
            ->where('connection_id', $connection->id)
            ->where('product_id', $product->id)
            ->when($variant, fn ($q) => $q->where('product_variant_id', $variant->id))
            ->get();

        foreach ($links as $link) {
            $this->queueUnpublish($link);
        }
    }

    /**
     * Bulk publish products.
     *
     * @param  list<int>  $productIds
     */
    public function bulkPublish(SalesChannelConnection $connection, array $productIds): int
    {
        $count = 0;

        DB::transaction(function () use ($connection, $productIds, &$count): void {
            $products = Product::query()
                ->whereIn('id', $productIds)
                ->with('variants')
                ->get();

            foreach ($products as $product) {
                foreach ($product->variants as $variant) {
                    $this->publish($connection, $product, $variant);
                    $count++;
                }
            }
        });

        return $count;
    }

    /**
     * Bulk exclude (unpublish) products.
     *
     * @param  list<int>  $productIds
     */
    public function bulkExclude(SalesChannelConnection $connection, array $productIds): int
    {
        $links = SalesChannelProductLink::query()
            ->where('connection_id', $connection->id)
            ->whereIn('product_id', $productIds)
            ->get();

        foreach ($links as $link) {
            $this->queueUnpublish($link);
        }

        return $links->count();
    }

    /**
     * Retry failed syncs for a connection.
     */
    public function retryFailed(SalesChannelConnection $connection): int
    {
        $failedLinks = SalesChannelProductLink::query()
            ->where('connection_id', $connection->id)
            ->where(function ($query): void {
                $query->where(function ($published): void {
                    $published->where('is_published', true)
                        ->where('sync_status', 'failed');
                })->orWhere('sync_status', 'unpublish_failed');
            })
            ->get();

        foreach ($failedLinks as $link) {
            if ($link->sync_status === 'unpublish_failed' || ! $link->is_published) {
                $this->queueUnpublish($link);

                continue;
            }

            $link->update(['sync_status' => 'pending']);
            SyncChannelProductJob::dispatch($connection->id, $link->product_id, $link->product_variant_id)
                ->afterCommit();
        }

        return $failedLinks->count();
    }

    private function queueUnpublish(SalesChannelProductLink $link): void
    {
        $link->update([
            'is_published' => false,
            'sync_status' => 'pending_unpublish',
            'last_error' => null,
        ]);

        UnpublishChannelProductJob::dispatch(
            $link->connection_id,
            $link->product_id,
            $link->product_variant_id,
        )->afterCommit();
    }

    /**
     * Create or update an override for a product on a specific channel.
     *
     * @param  array<string, mixed>  $data
     */
    public function upsertOverride(SalesChannelConnection $connection, Product $product, array $data): SalesChannelProductOverride
    {
        return SalesChannelProductOverride::query()->updateOrCreate(
            [
                'connection_id' => $connection->id,
                'product_id' => $product->id,
            ],
            array_filter([
                'title' => $data['title'] ?? null,
                'description' => $data['description'] ?? null,
                'brand' => $data['brand'] ?? null,
                'extra' => $data['extra'] ?? null,
            ], fn ($v) => $v !== null),
        );
    }

    public function deleteOverride(SalesChannelConnection $connection, Product $product): bool
    {
        return (bool) SalesChannelProductOverride::query()
            ->where('connection_id', $connection->id)
            ->where('product_id', $product->id)
            ->delete();
    }
}
