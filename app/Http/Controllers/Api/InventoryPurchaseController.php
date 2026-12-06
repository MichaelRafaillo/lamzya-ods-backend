<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\ListInventoryPurchasesRequest;
use App\Http\Requests\Inventory\StoreInventoryPurchaseRequest;
use App\Http\Requests\Inventory\UpdateInventoryPurchaseRequest;
use App\Http\Resources\InventoryPurchaseResource;
use App\Models\InventoryPurchase;
use App\Services\Inventory\InventoryPurchaseService;
use Illuminate\Http\JsonResponse;

class InventoryPurchaseController extends Controller
{
    public function __construct(
        private readonly InventoryPurchaseService $inventoryPurchaseService,
    ) {}

    public function index(ListInventoryPurchasesRequest $request): JsonResponse
    {
        $paginator = $this->inventoryPurchaseService->list($request->validated());

        return response()->json([
            'data' => InventoryPurchaseResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreInventoryPurchaseRequest $request): JsonResponse
    {
        $purchase = $this->inventoryPurchaseService->create(
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'message' => 'Purchase created successfully.',
            'data' => new InventoryPurchaseResource($purchase),
        ], 201);
    }

    public function show(InventoryPurchase $inventoryPurchase): JsonResponse
    {
        $this->authorize('view', $inventoryPurchase);

        return response()->json([
            'data' => new InventoryPurchaseResource(
                $this->inventoryPurchaseService->loadFull($inventoryPurchase),
            ),
        ]);
    }

    public function update(
        UpdateInventoryPurchaseRequest $request,
        InventoryPurchase $inventoryPurchase,
    ): JsonResponse {
        $purchase = $this->inventoryPurchaseService->update(
            $inventoryPurchase,
            $request->validated(),
        );

        return response()->json([
            'message' => 'Purchase updated successfully.',
            'data' => new InventoryPurchaseResource($purchase),
        ]);
    }

    public function receive(InventoryPurchase $inventoryPurchase): JsonResponse
    {
        $this->authorize('receive', $inventoryPurchase);

        $purchase = $this->inventoryPurchaseService->receive(
            $inventoryPurchase,
            request()->user(),
        );

        return response()->json([
            'message' => 'Stock received successfully.',
            'data' => new InventoryPurchaseResource($purchase),
        ]);
    }

    public function cancel(InventoryPurchase $inventoryPurchase): JsonResponse
    {
        $this->authorize('cancel', $inventoryPurchase);

        $purchase = $this->inventoryPurchaseService->cancel($inventoryPurchase);

        return response()->json([
            'message' => 'Purchase cancelled successfully.',
            'data' => new InventoryPurchaseResource($purchase),
        ]);
    }
}
