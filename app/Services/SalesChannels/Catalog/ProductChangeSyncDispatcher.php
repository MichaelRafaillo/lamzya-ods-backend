<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Catalog;

use App\Jobs\SyncChannelProductJob;
use App\Models\Product;
use App\Models\SalesChannelProductLink;
use Illuminate\Support\Facades\Cache;

/**
 * Debounced re-sync of published channel links after catalog changes.
 */
class ProductChangeSyncDispatcher
{
    public function queueForProduct(Product $product): void
    {
        $links = SalesChannelProductLink::query()
            ->where('product_id', $product->id)
            ->where('is_published', true)
            ->get();

        foreach ($links as $link) {
            $cacheKey = sprintf(
                'sc:sync:debounce:%d:%d:%s',
                $link->connection_id,
                $link->product_id,
                $link->product_variant_id ?? 'null',
            );

            if (! Cache::add($cacheKey, true, now()->addSeconds(15))) {
                continue;
            }

            SyncChannelProductJob::dispatch(
                $link->connection_id,
                $link->product_id,
                $link->product_variant_id,
            )
                ->delay(now()->addSeconds(5))
                ->afterCommit();
        }
    }
}
