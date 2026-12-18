<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Discount\StoreDiscountRequest;
use App\Http\Requests\Discount\UpdateDiscountRequest;
use App\Http\Resources\DiscountResource;
use App\Models\Discount;
use App\Services\Checkout\DiscountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DiscountController extends Controller
{
    public function __construct(
        private readonly DiscountService $discounts,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Discount::class);

        $paginator = $this->discounts->list($request->only([
            'search',
            'is_active',
            'type',
            'method',
            'class',
            'per_page',
            'page',
        ]));

        return response()->json([
            'data' => DiscountResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreDiscountRequest $request): JsonResponse
    {
        $this->authorize('create', Discount::class);

        $discount = $this->discounts->create($request->validated());

        return response()->json([
            'message' => 'Discount created successfully.',
            'data' => new DiscountResource($discount),
        ], 201);
    }

    public function show(Discount $discount): JsonResponse
    {
        $this->authorize('view', $discount);

        $discount->load(['collections', 'products', 'customerSegments']);

        return response()->json([
            'data' => new DiscountResource($discount),
        ]);
    }

    public function update(UpdateDiscountRequest $request, Discount $discount): JsonResponse
    {
        $this->authorize('update', $discount);

        $updated = $this->discounts->update($discount, $request->validated());

        return response()->json([
            'message' => 'Discount updated successfully.',
            'data' => new DiscountResource($updated),
        ]);
    }

    public function destroy(Discount $discount): JsonResponse
    {
        $this->authorize('delete', $discount);

        $this->discounts->delete($discount);

        return response()->json([
            'message' => 'Discount deleted successfully.',
        ]);
    }
}
