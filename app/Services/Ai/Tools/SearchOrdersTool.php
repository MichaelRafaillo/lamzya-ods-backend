<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderService;
use Illuminate\Support\Facades\Gate;

class SearchOrdersTool implements AiTool
{
    public function __construct(
        private readonly OrderService $orders,
    ) {}

    public function name(): string
    {
        return 'search_orders';
    }

    public function description(): string
    {
        return 'Search live Lamzya orders by order number, customer name/email/phone, tracking number, or status. Use for questions about current order state.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => [
                    'type' => 'string',
                    'description' => 'Order number, customer name, email, phone, or tracking number.',
                ],
                'status' => [
                    'type' => 'string',
                    'description' => 'Optional order status filter (e.g. new, confirmed, packaged, out_for_delivery, delivered, cancelled).',
                ],
                'limit' => [
                    'type' => 'integer',
                    'description' => 'Max results (1-15). Default 8.',
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        if (! Gate::forUser($actor)->allows('viewAny', Order::class)) {
            return ['error' => 'Forbidden: you cannot view orders.', 'orders' => []];
        }

        $limit = max(1, min(15, (int) ($arguments['limit'] ?? 8)));
        $filters = [
            'search' => isset($arguments['search']) ? trim((string) $arguments['search']) : '',
            'status' => isset($arguments['status']) ? trim((string) $arguments['status']) : '',
            'per_page' => $limit,
            'page' => 1,
        ];

        $paginator = $this->orders->list(array_filter($filters, fn ($v) => $v !== '' && $v !== null), $actor);

        $orders = collect($paginator->items())->map(function (Order $order): array {
            $snapshot = is_array($order->customer_snapshot) ? $order->customer_snapshot : [];

            return [
                'id' => $order->id,
                'number' => $order->number,
                'status' => $order->status?->value ?? (string) $order->status,
                'total_price' => (float) $order->total_price,
                'is_paid' => (bool) $order->is_paid,
                'payment_method' => $order->payment_method?->value ?? $order->payment_method,
                'shipment_method' => $order->shipment_method?->value ?? $order->shipment_method,
                'delivery_date' => $order->delivery_date?->toDateString(),
                'ordered_at' => $order->ordered_at?->toIso8601String() ?? $order->created_at?->toIso8601String(),
                'customer_name' => $snapshot['display_name'] ?? $order->name,
                'customer_phone' => $snapshot['phone'] ?? null,
                'items_count' => $order->items_count ?? $order->items->count(),
                'tracking' => $order->bosta_tracking_number,
            ];
        })->values()->all();

        return [
            'count' => count($orders),
            'total_matched' => $paginator->total(),
            'orders' => $orders,
        ];
    }
}
