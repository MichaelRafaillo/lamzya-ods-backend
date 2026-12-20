<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Catalog;

use App\Jobs\SyncChannelCatalogJob;
use App\Jobs\SyncChannelProductJob;
use App\Models\SalesChannelConnection;
use App\Models\SalesChannelProductLink;
use App\Models\SalesChannelSyncRun;
use App\Models\User;

class CatalogSyncService
{
    /**
     * Start a full catalog sync run for a connection.
     */
    public function startSync(SalesChannelConnection $connection, ?User $actor = null): SalesChannelSyncRun
    {
        $publishedLinks = SalesChannelProductLink::query()
            ->where('connection_id', $connection->id)
            ->where('is_published', true)
            ->get();

        $syncRun = SalesChannelSyncRun::query()->create([
            'connection_id' => $connection->id,
            'type' => 'catalog_full',
            'status' => 'running',
            'total' => $publishedLinks->count(),
            'succeeded' => 0,
            'failed' => 0,
            'triggered_by' => $actor?->id,
            'started_at' => now(),
            'meta' => [],
        ]);

        foreach ($publishedLinks as $link) {
            SyncChannelProductJob::dispatch(
                $connection->id,
                $link->product_id,
                $link->product_variant_id,
                $syncRun->id,
            )->afterCommit();
        }

        return $syncRun;
    }

    /**
     * Queue a full catalog sync as a background job.
     */
    public function queueSync(SalesChannelConnection $connection, ?User $actor = null): SalesChannelSyncRun
    {
        $publishedLinks = SalesChannelProductLink::query()
            ->where('connection_id', $connection->id)
            ->where('is_published', true)
            ->count();

        $syncRun = SalesChannelSyncRun::query()->create([
            'connection_id' => $connection->id,
            'type' => 'catalog_full',
            'status' => 'queued',
            'total' => $publishedLinks,
            'succeeded' => 0,
            'failed' => 0,
            'triggered_by' => $actor?->id,
            'meta' => [],
        ]);

        SyncChannelCatalogJob::dispatch($connection->id, $syncRun->id)
            ->afterCommit();

        return $syncRun;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentSyncRuns(SalesChannelConnection $connection, int $limit = 10): array
    {
        return $connection->syncRuns()
            ->with('actor:id,name')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (SalesChannelSyncRun $run): array => [
                'id' => $run->id,
                'type' => $run->type,
                'status' => $run->status,
                'total' => $run->total,
                'succeeded' => $run->succeeded,
                'failed' => $run->failed,
                'triggered_by' => $run->actor ? [
                    'id' => $run->actor->id,
                    'name' => $run->actor->name,
                ] : null,
                'started_at' => $run->started_at?->toIso8601String(),
                'finished_at' => $run->finished_at?->toIso8601String(),
                'created_at' => $run->created_at?->toIso8601String(),
            ])
            ->all();
    }
}
