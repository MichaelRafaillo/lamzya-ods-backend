<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\ListInventoryTransfersRequest;
use App\Http\Requests\Inventory\StoreInventoryTransferRequest;
use App\Http\Requests\Inventory\UpdateInventoryTransferRequest;
use App\Http\Resources\InventoryTransferResource;
use App\Models\InventoryTransfer;
use App\Services\Inventory\InventoryTransferService;
use Illuminate\Http\JsonResponse;

class InventoryTransferController extends Controller
{
    public function __construct(
        private readonly InventoryTransferService $inventoryTransferService,
    ) {}

    public function index(ListInventoryTransfersRequest $request): JsonResponse
    {
        $paginator = $this->inventoryTransferService->list($request->validated());

        return response()->json([
            'data' => InventoryTransferResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreInventoryTransferRequest $request): JsonResponse
    {
        $transfer = $this->inventoryTransferService->create(
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'message' => 'Transfer created successfully.',
            'data' => new InventoryTransferResource($transfer),
        ], 201);
    }

    public function show(InventoryTransfer $inventoryTransfer): JsonResponse
    {
        $this->authorize('view', $inventoryTransfer);

        return response()->json([
            'data' => new InventoryTransferResource(
                $this->inventoryTransferService->loadFull($inventoryTransfer),
            ),
        ]);
    }

    public function update(
        UpdateInventoryTransferRequest $request,
        InventoryTransfer $inventoryTransfer,
    ): JsonResponse {
        $transfer = $this->inventoryTransferService->update(
            $inventoryTransfer,
            $request->validated(),
        );

        return response()->json([
            'message' => 'Transfer updated successfully.',
            'data' => new InventoryTransferResource($transfer),
        ]);
    }

    public function approve(InventoryTransfer $inventoryTransfer): JsonResponse
    {
        $this->authorize('approve', $inventoryTransfer);

        $transfer = $this->inventoryTransferService->approve(
            $inventoryTransfer,
            request()->user(),
        );

        return response()->json([
            'message' => 'Transfer approved successfully.',
            'data' => new InventoryTransferResource($transfer),
        ]);
    }

    public function cancel(InventoryTransfer $inventoryTransfer): JsonResponse
    {
        $this->authorize('cancel', $inventoryTransfer);

        $transfer = $this->inventoryTransferService->cancel($inventoryTransfer);

        return response()->json([
            'message' => 'Transfer cancelled successfully.',
            'data' => new InventoryTransferResource($transfer),
        ]);
    }
}
