<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\SalesChannelConnection;
use App\Models\SalesChannelProductLink;
use App\Models\SalesChannelSyncRun;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncChannelCatalogJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        private readonly int $connectionId,
        private readonly int $syncRunId,
    ) {}

    public function handle(): void
    {
        $connection = SalesChannelConnection::query()->find($this->connectionId);
        $syncRun = SalesChannelSyncRun::query()->find($this->syncRunId);

        if (! $connection || ! $syncRun) {
            Log::warning('SyncChannelCatalogJob: connection or sync run not found', [
                'connection_id' => $this->connectionId,
                'sync_run_id' => $this->syncRunId,
            ]);

            return;
        }

        $syncRun->update([
            'status' => 'running',
            'started_at' => now(),
        ]);

        $links = SalesChannelProductLink::query()
            ->where('connection_id', $this->connectionId)
            ->where('is_published', true)
            ->get();

        $syncRun->update(['total' => $links->count()]);

        foreach ($links as $link) {
            SyncChannelProductJob::dispatch(
                $this->connectionId,
                $link->product_id,
                $link->product_variant_id,
                $this->syncRunId,
            )->afterCommit();
        }
    }
}
