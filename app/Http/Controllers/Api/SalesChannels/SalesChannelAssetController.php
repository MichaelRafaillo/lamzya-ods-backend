<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SalesChannels;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalesChannels\SelectAssetsRequest;
use App\Models\SalesChannelAsset;
use App\Services\SalesChannels\ChannelManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SalesChannelAssetController extends Controller
{
    public function __construct(
        private readonly ChannelManager $manager,
    ) {}

    /**
     * Fetch remote assets from the provider and persist them locally.
     */
    public function index(string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('manageCatalogs', $connection);
        $adapter = $this->manager->adapter($providerKey);

        $remoteAssets = $adapter->listAssets($connection);

        DB::transaction(function () use ($connection, $remoteAssets): void {
            foreach ($remoteAssets as $remote) {
                SalesChannelAsset::query()->updateOrCreate(
                    [
                        'connection_id' => $connection->id,
                        'type' => $remote['type'],
                        'external_id' => $remote['external_id'],
                    ],
                    [
                        'name' => $remote['name'],
                        'meta' => $remote['meta'] ?? null,
                    ],
                );
            }
        });

        $assets = $connection->assets()->orderBy('type')->orderBy('name')->get();

        return response()->json([
            'data' => $assets->map(fn (SalesChannelAsset $asset) => [
                'id' => $asset->id,
                'type' => $asset->type,
                'external_id' => $asset->external_id,
                'name' => $asset->name,
                'is_selected' => $asset->is_selected,
                'meta' => $asset->meta,
            ])->values()->all(),
        ]);
    }

    /**
     * Save asset selections.
     */
    public function select(SelectAssetsRequest $request, string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('manageCatalogs', $connection);
        $adapter = $this->manager->adapter($providerKey);

        $adapter->selectAssets($connection, $request->validated('selections'));

        return response()->json([
            'message' => 'Asset selections saved.',
        ]);
    }
}
