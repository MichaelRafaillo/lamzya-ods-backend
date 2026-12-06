<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreInventoryRequest;
use App\Http\Requests\Inventory\UpdateInventoryRequest;
use App\Http\Resources\InventoryResource;
use App\Models\Inventory;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Inventory::class);

        $inventories = $this->inventoryService->list($request->only([
            'search',
            'is_active',
            'is_storefront',
            'per_page',
        ]));

        return InventoryResource::collection($inventories);
    }

    public function options(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Inventory::class);

        return response()->json([
            'data' => $this->inventoryService->options(),
        ]);
    }

    public function store(StoreInventoryRequest $request): JsonResponse
    {
        $inventory = $this->inventoryService->create($request->validated());

        return response()->json([
            'message' => 'Inventory created successfully.',
            'data' => new InventoryResource($inventory),
        ], 201);
    }

    public function show(Inventory $inventory): InventoryResource
    {
        $this->authorize('view', $inventory);

        $inventory->loadCount('stock');

        return new InventoryResource($inventory);
    }

    public function update(UpdateInventoryRequest $request, Inventory $inventory): JsonResponse
    {
        $inventory = $this->inventoryService->update($inventory, $request->validated());

        return response()->json([
            'message' => 'Inventory updated successfully.',
            'data' => new InventoryResource($inventory),
        ]);
    }

    public function destroy(Inventory $inventory): JsonResponse
    {
        $this->authorize('delete', $inventory);

        $this->inventoryService->delete($inventory);

        return response()->json([
            'message' => 'Inventory deleted successfully.',
        ]);
    }
}
