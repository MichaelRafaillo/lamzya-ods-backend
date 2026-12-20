<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SalesChannels;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SalesChannels\Catalog\CatalogSyncService;
use App\Services\SalesChannels\ChannelManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesChannelCatalogController extends Controller
{
    public function __construct(
        private readonly ChannelManager $manager,
        private readonly CatalogSyncService $syncService,
    ) {}

    /**
     * Start a catalog sync for the channel.
     */
    public function sync(Request $request, string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('syncProducts', $connection);

        /** @var User|null $user */
        $user = $request->user();

        $syncRun = $this->syncService->queueSync($connection, $user);

        return response()->json([
            'message' => 'Catalog sync has been queued.',
            'data' => [
                'sync_run_id' => $syncRun->id,
                'status' => $syncRun->status,
                'total' => $syncRun->total,
            ],
        ]);
    }

    /**
     * List recent sync runs for the channel.
     */
    public function syncRuns(string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('view', $connection);

        return response()->json([
            'data' => $this->syncService->recentSyncRuns($connection),
        ]);
    }
}
