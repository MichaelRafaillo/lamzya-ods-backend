<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShippingRate\StoreShippingRateRequest;
use App\Http\Requests\ShippingRate\UpdateShippingRateRequest;
use App\Http\Resources\ShippingRateResource;
use App\Models\ShippingRate;
use App\Services\Checkout\ShippingRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShippingRateController extends Controller
{
    public function __construct(
        private readonly ShippingRateService $shippingRates,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ShippingRate::class);

        $paginator = $this->shippingRates->list($request->only(['search', 'is_active', 'per_page', 'page']));

        return response()->json([
            'data' => ShippingRateResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreShippingRateRequest $request): JsonResponse
    {
        $this->authorize('create', ShippingRate::class);

        $rate = $this->shippingRates->create($request->validated());

        return response()->json([
            'message' => 'Shipping rate created successfully.',
            'data' => new ShippingRateResource($rate),
        ], 201);
    }

    public function show(ShippingRate $shipping_rate): JsonResponse
    {
        $this->authorize('view', $shipping_rate);

        return response()->json([
            'data' => new ShippingRateResource($shipping_rate),
        ]);
    }

    public function update(UpdateShippingRateRequest $request, ShippingRate $shipping_rate): JsonResponse
    {
        $this->authorize('update', $shipping_rate);

        $rate = $this->shippingRates->update($shipping_rate, $request->validated());

        return response()->json([
            'message' => 'Shipping rate updated successfully.',
            'data' => new ShippingRateResource($rate),
        ]);
    }

    public function destroy(ShippingRate $shipping_rate): JsonResponse
    {
        $this->authorize('delete', $shipping_rate);

        $this->shippingRates->delete($shipping_rate);

        return response()->json([
            'message' => 'Shipping rate deleted successfully.',
        ]);
    }
}
