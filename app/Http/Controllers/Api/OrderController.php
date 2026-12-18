<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\BulkTransitionOrderStatusRequest;
use App\Http\Requests\Order\StoreOrderCommentRequest;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Requests\Order\TransitionOrderStatusRequest;
use App\Http\Requests\Order\UpdateOrderFeedbackRequest;
use App\Http\Requests\Order\UpdateOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Analytics\OrderConversionService;
use App\Services\Orders\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly OrderConversionService $orderConversion,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Order::class);

        $orders = $this->orderService->list($request->only([
            'search',
            'status',
            'shipment_method',
            'payment_method',
            'feedback_status',
            'driver_user_id',
            'customer_id',
            'is_paid',
            'delivery_date',
            'assignment',
            'sort',
            'per_page',
            'page',
        ]), $request->user());

        return OrderResource::collection($orders);
    }

    public function assignmentStats(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Order::class);

        $data = $request->validate([
            'delivery_date' => ['required', 'date'],
        ]);

        return response()->json([
            'data' => $this->orderService->assignmentStats(
                $data['delivery_date'],
                $request->user(),
            ),
        ]);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orderService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Order created successfully.',
            'data' => new OrderResource($order),
        ], 201);
    }

    public function show(Order $order): OrderResource
    {
        $this->authorize('view', $order);

        $full = $this->orderService->loadFull($order);

        return (new OrderResource($full))->withConversion(
            $this->orderConversion->summarize($full),
        );
    }

    public function update(UpdateOrderRequest $request, Order $order): JsonResponse
    {
        $order = $this->orderService->update($order, $request->validated());

        return response()->json([
            'message' => 'Order updated successfully.',
            'data' => new OrderResource($order),
        ]);
    }

    public function updateFeedback(UpdateOrderFeedbackRequest $request, Order $order): JsonResponse
    {
        $order = $this->orderService->updateFeedback($order, $request->validated());

        return response()->json([
            'message' => 'Order feedback updated successfully.',
            'data' => new OrderResource($order),
        ]);
    }

    public function transitionStatus(TransitionOrderStatusRequest $request, Order $order): JsonResponse
    {
        $data = $request->validated();
        $order = $this->orderService->transitionStatus(
            $order,
            OrderStatus::from($data['status']),
            $request->user(),
            $data['note'] ?? null,
            Arr::only($data, [
                'delivery_date',
                'packaging_note',
                'shipment_note',
                'shipment_method',
                'driver_user_id',
                'bosta_delivery_id',
                'bosta_tracking_number',
                'payment_method',
                'bosta_cod_collected',
            ]),
        );

        return response()->json([
            'message' => 'Order status updated successfully.',
            'data' => new OrderResource($order),
        ]);
    }

    public function bulkTransitionStatus(BulkTransitionOrderStatusRequest $request): JsonResponse
    {
        $data = $request->validated();
        $orders = $this->orderService->bulkTransitionStatus(
            $data['order_ids'],
            OrderStatus::from($data['status']),
            $request->user(),
            $data['note'] ?? null,
            Arr::only($data, [
                'delivery_date',
                'packaging_note',
                'shipment_note',
                'shipment_method',
                'driver_user_id',
                'bosta_delivery_id',
                'bosta_tracking_number',
                'payment_method',
                'bosta_cod_collected',
            ]),
        );

        $count = count($orders);

        return response()->json([
            'message' => $count === 1
                ? '1 order status updated successfully.'
                : "{$count} order statuses updated successfully.",
            'data' => OrderResource::collection(collect($orders)),
        ]);
    }

    public function addComment(StoreOrderCommentRequest $request, Order $order): JsonResponse
    {
        $order = $this->orderService->addComment(
            $order,
            $request->validated('description'),
            $request->user(),
        );

        return response()->json([
            'message' => 'Comment added successfully.',
            'data' => new OrderResource($order),
        ], 201);
    }

    public function destroy(Order $order): JsonResponse
    {
        $this->authorize('delete', $order);

        $this->orderService->delete($order);

        return response()->json([
            'message' => 'Order deleted successfully.',
        ]);
    }
}
