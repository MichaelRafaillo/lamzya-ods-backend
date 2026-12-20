<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SalesChannels;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalesChannels\PublishProductsRequest;
use App\Http\Requests\SalesChannels\UpdateOverrideRequest;
use App\Models\Product;
use App\Models\SalesChannelProductLink;
use App\Models\SalesChannelProductOverride;
use App\Services\SalesChannels\Catalog\ProductPublishService;
use App\Services\SalesChannels\ChannelManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesChannelProductController extends Controller
{
    public function __construct(
        private readonly ChannelManager $manager,
        private readonly ProductPublishService $publishService,
    ) {}

    /**
     * List product links for a channel.
     */
    public function index(Request $request, string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('view', $connection);

        $links = SalesChannelProductLink::query()
            ->where('connection_id', $connection->id)
            ->with(['product:id,name,slug', 'variant:id,title,sku'])
            ->orderByDesc('updated_at')
            ->paginate((int) $request->input('per_page', 25));

        return response()->json([
            'data' => $links->getCollection()->map(fn (SalesChannelProductLink $link) => [
                'id' => $link->id,
                'product_id' => $link->product_id,
                'product_name' => $link->product?->name,
                'product_slug' => $link->product?->slug,
                'variant_id' => $link->product_variant_id,
                'variant_title' => $link->variant?->title,
                'variant_sku' => $link->variant?->sku,
                'is_published' => $link->is_published,
                'sync_status' => $link->sync_status,
                'external_id' => $link->external_id,
                'last_error' => $link->last_error,
                'last_synced_at' => $link->last_synced_at?->toIso8601String(),
            ])->all(),
            'meta' => [
                'current_page' => $links->currentPage(),
                'last_page' => $links->lastPage(),
                'per_page' => $links->perPage(),
                'total' => $links->total(),
            ],
        ]);
    }

    /**
     * Bulk publish products to a channel.
     */
    public function bulkPublish(PublishProductsRequest $request, string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('manageCatalogs', $connection);
        $count = $this->publishService->bulkPublish($connection, $request->validated('product_ids'));

        return response()->json([
            'message' => "{$count} product variants queued for sync.",
            'data' => ['count' => $count],
        ]);
    }

    /**
     * Bulk exclude products from a channel.
     */
    public function bulkExclude(PublishProductsRequest $request, string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('manageCatalogs', $connection);
        $count = $this->publishService->bulkExclude($connection, $request->validated('product_ids'));

        return response()->json([
            'message' => "{$count} product links unpublished.",
            'data' => ['count' => $count],
        ]);
    }

    /**
     * Retry failed syncs.
     */
    public function retryFailed(string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('syncProducts', $connection);
        $count = $this->publishService->retryFailed($connection);

        return response()->json([
            'message' => "{$count} failed items re-queued.",
            'data' => ['count' => $count],
        ]);
    }

    /**
     * Get override for a product on a channel.
     */
    public function showOverride(string $providerKey, Product $product): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('view', $connection);

        $override = SalesChannelProductOverride::query()
            ->where('connection_id', $connection->id)
            ->where('product_id', $product->id)
            ->first();

        return response()->json([
            'data' => $override ? [
                'id' => $override->id,
                'title' => $override->title,
                'description' => $override->description,
                'brand' => $override->brand,
                'extra' => $override->extra,
            ] : null,
        ]);
    }

    /**
     * Create or update override for a product on a channel.
     */
    public function upsertOverride(UpdateOverrideRequest $request, string $providerKey, Product $product): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('manageCatalogs', $connection);
        $override = $this->publishService->upsertOverride($connection, $product, $request->validated());

        return response()->json([
            'message' => 'Product override saved.',
            'data' => [
                'id' => $override->id,
                'title' => $override->title,
                'description' => $override->description,
                'brand' => $override->brand,
                'extra' => $override->extra,
            ],
        ]);
    }

    /**
     * Delete override for a product on a channel.
     */
    public function deleteOverride(string $providerKey, Product $product): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('manageCatalogs', $connection);
        $this->publishService->deleteOverride($connection, $product);

        return response()->json([
            'message' => 'Product override deleted.',
        ]);
    }
}
