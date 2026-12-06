<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\AdjustInventoryStockRequest;
use App\Http\Requests\Inventory\ListInventoryTransactionsRequest;
use App\Http\Requests\Inventory\ReserveInventoryStockRequest;
use App\Http\Requests\Inventory\UpdateInventoryStockRequest;
use App\Http\Resources\InventoryStockResource;
use App\Http\Resources\InventoryTransactionResource;
use App\Models\Inventory;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryStockService;
use Illuminate\Http\JsonResponse;

class InventoryStockController extends Controller
{
    public function __construct(
        private readonly InventoryStockService $inventoryStockService,
    ) {}

    public function index(Inventory $inventory): JsonResponse
    {
        $this->authorize('view', $inventory);

        $stock = $this->inventoryStockService->listForInventory($inventory);

        return response()->json([
            'data' => InventoryStockResource::collection($stock),
        ]);
    }

    public function transactions(
        ListInventoryTransactionsRequest $request,
        Inventory $inventory,
    ): JsonResponse {
        $paginator = $this->inventoryStockService->listTransactions(
            $inventory,
            $request->validated(),
        );

        return response()->json([
            'data' => InventoryTransactionResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function update(
        UpdateInventoryStockRequest $request,
        Inventory $inventory,
        ProductVariant $variant,
    ): JsonResponse {
        $this->authorize('update', $inventory);

        $stock = $this->inventoryStockService->updateQuantity(
            $inventory,
            $variant,
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'message' => 'Stock updated successfully.',
            'data' => new InventoryStockResource($stock),
        ]);
    }

    public function adjust(
        AdjustInventoryStockRequest $request,
        Inventory $inventory,
        ProductVariant $variant,
    ): JsonResponse {
        $this->authorize('update', $inventory);

        $stock = $this->inventoryStockService->adjustByDelta(
            $inventory,
            $variant,
            (int) $request->validated('quantity_delta'),
            $request->user(),
        );

        return response()->json([
            'message' => 'Stock adjusted successfully.',
            'data' => new InventoryStockResource($stock),
        ]);
    }

    public function reserve(
        ReserveInventoryStockRequest $request,
        Inventory $inventory,
        ProductVariant $variant,
    ): JsonResponse {
        $this->authorize('update', $inventory);

        $stock = $this->inventoryStockService->updateReservedQuantity(
            $inventory,
            $variant,
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'message' => 'Reserved quantity updated successfully.',
            'data' => new InventoryStockResource($stock),
        ]);
    }
}
