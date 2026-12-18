<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerSegment\StoreCustomerSegmentRequest;
use App\Http\Requests\CustomerSegment\UpdateCustomerSegmentRequest;
use App\Http\Resources\CustomerSegmentResource;
use App\Models\CustomerSegment;
use App\Services\Customers\CustomerSegmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerSegmentController extends Controller
{
    public function __construct(
        private readonly CustomerSegmentService $segmentService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CustomerSegment::class);

        $segments = $this->segmentService->list($request->only(['search', 'per_page']));

        return CustomerSegmentResource::collection($segments);
    }

    public function options(): JsonResponse
    {
        $this->authorize('viewAny', CustomerSegment::class);

        return response()->json([
            'data' => $this->segmentService->options(),
        ]);
    }

    public function store(StoreCustomerSegmentRequest $request): JsonResponse
    {
        $segment = $this->segmentService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Segment created successfully.',
            'data' => new CustomerSegmentResource($segment),
        ], 201);
    }

    public function show(Request $request, CustomerSegment $customerSegment): JsonResponse
    {
        $this->authorize('view', $customerSegment);

        $segment = $this->segmentService->loadFull($customerSegment);
        $members = $this->segmentService->members(
            $segment,
            max(1, min((int) $request->integer('per_page', 25), 100)),
        );

        return response()->json([
            'data' => [
                'segment' => new CustomerSegmentResource($segment),
                'count' => $members['count'],
                'percent' => $members['percent'],
                'show_columns' => $members['show_columns'],
                'customers' => [
                    'data' => $members['customers']->getCollection()->map(
                        fn ($customer) => $customer->segment_row,
                    )->values()->all(),
                    'meta' => [
                        'current_page' => $members['customers']->currentPage(),
                        'last_page' => $members['customers']->lastPage(),
                        'per_page' => $members['customers']->perPage(),
                        'total' => $members['customers']->total(),
                    ],
                ],
            ],
        ]);
    }

    public function update(UpdateCustomerSegmentRequest $request, CustomerSegment $customerSegment): JsonResponse
    {
        $segment = $this->segmentService->update($customerSegment, $request->validated());

        return response()->json([
            'message' => 'Segment updated successfully.',
            'data' => new CustomerSegmentResource($segment),
        ]);
    }

    public function destroy(CustomerSegment $customerSegment): JsonResponse
    {
        $this->authorize('delete', $customerSegment);
        $this->segmentService->delete($customerSegment);

        return response()->json([
            'message' => 'Segment deleted successfully.',
        ]);
    }

    public function duplicate(Request $request, CustomerSegment $customerSegment): JsonResponse
    {
        $this->authorize('create', CustomerSegment::class);

        $segment = $this->segmentService->duplicate($customerSegment, $request->user());

        return response()->json([
            'message' => 'Segment duplicated successfully.',
            'data' => new CustomerSegmentResource($segment),
        ], 201);
    }

    public function preview(Request $request): JsonResponse
    {
        $this->authorize('create', CustomerSegment::class);

        $validated = $request->validate([
            'query_text' => ['required', 'string', 'max:10000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $preview = $this->segmentService->preview($validated);

        return response()->json([
            'data' => [
                'count' => $preview['count'],
                'percent' => $preview['percent'],
                'show_columns' => $preview['show_columns'],
                'customers' => [
                    'data' => $preview['customers']->getCollection()->map(
                        fn ($customer) => $customer->segment_row,
                    )->values()->all(),
                    'meta' => [
                        'current_page' => $preview['customers']->currentPage(),
                        'last_page' => $preview['customers']->lastPage(),
                        'per_page' => $preview['customers']->perPage(),
                        'total' => $preview['customers']->total(),
                    ],
                ],
            ],
        ]);
    }

    public function sync(CustomerSegment $customerSegment): JsonResponse
    {
        $this->authorize('update', $customerSegment);

        $segment = $this->segmentService->sync($customerSegment);

        return response()->json([
            'message' => 'Segment membership synced.',
            'data' => new CustomerSegmentResource($segment),
        ]);
    }
}
