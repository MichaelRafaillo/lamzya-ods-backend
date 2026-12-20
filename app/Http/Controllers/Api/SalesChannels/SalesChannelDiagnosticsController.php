<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SalesChannels;

use App\Http\Controllers\Controller;
use App\Models\SalesChannelEventDelivery;
use App\Models\SalesChannelProductLink;
use App\Models\SalesChannelSyncItem;
use App\Services\SalesChannels\ChannelManager;
use Illuminate\Http\JsonResponse;

class SalesChannelDiagnosticsController extends Controller
{
    public function __construct(
        private readonly ChannelManager $manager,
    ) {}

    /**
     * Recent errors, deliveries, and sync failures for diagnostics.
     */
    public function index(string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('viewDiagnostics', $connection);

        $recentDeliveries = SalesChannelEventDelivery::query()
            ->where('connection_id', $connection->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (SalesChannelEventDelivery $d) => [
                'id' => $d->id,
                'event_id' => $d->event_id,
                'event_name' => $d->event_name,
                'channel' => $d->channel,
                'status' => $d->status,
                'attempts' => $d->attempts,
                'delivered_at' => $d->delivered_at?->toIso8601String(),
                'created_at' => $d->created_at?->toIso8601String(),
            ]);

        $failedSyncs = SalesChannelProductLink::query()
            ->where('connection_id', $connection->id)
            ->where('sync_status', 'failed')
            ->with(['product:id,name,slug', 'variant:id,title,sku'])
            ->orderByDesc('updated_at')
            ->limit(20)
            ->get()
            ->map(fn (SalesChannelProductLink $link) => [
                'product_id' => $link->product_id,
                'product_name' => $link->product?->name,
                'variant_id' => $link->product_variant_id,
                'variant_sku' => $link->variant?->sku,
                'last_error' => $link->last_error,
                'updated_at' => $link->updated_at?->toIso8601String(),
            ]);

        $recentSyncItems = SalesChannelSyncItem::query()
            ->whereHas('syncRun', fn ($q) => $q->where('connection_id', $connection->id))
            ->where('status', 'failed')
            ->with(['product:id,name'])
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (SalesChannelSyncItem $item) => [
                'sync_run_id' => $item->sync_run_id,
                'product_id' => $item->product_id,
                'product_name' => $item->product?->name,
                'status' => $item->status,
                'message' => $item->message,
                'created_at' => $item->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'data' => [
                'recent_deliveries' => $recentDeliveries,
                'failed_syncs' => $failedSyncs,
                'recent_sync_errors' => $recentSyncItems,
            ],
        ]);
    }
}
