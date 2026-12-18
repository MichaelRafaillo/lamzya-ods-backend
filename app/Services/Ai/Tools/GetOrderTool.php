<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderService;
use Illuminate\Support\Facades\Gate;

class GetOrderTool implements AiTool
{
    public function __construct(
        private readonly OrderService $orders,
    ) {}

    public function name(): string
    {
        return 'get_order';
    }

    public function description(): string
    {
        return 'Fetch one live order by database id or order number, including line items and shipping summary.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'order_id' => [
                    'type' => 'integer',
                    'description' => 'Internal order id.',
                ],
                'order_number' => [
                    'type' => 'integer',
                    'description' => 'Public order number.',
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        $order = null;

        if (! empty($arguments['order_id'])) {
            $order = Order::query()->find((int) $arguments['order_id']);
        } elseif (! empty($arguments['order_number'])) {
            $order = Order::query()->where('number', (int) $arguments['order_number'])->first();
        }

        if ($order === null) {
            return ['error' => 'Order not found.', 'order' => null];
        }

        if (! Gate::forUser($actor)->allows('view', $order)) {
            return ['error' => 'Forbidden: you cannot view this order.', 'order' => null];
        }

        $full = $this->orders->loadFull($order);
        $snapshot = is_array($full->customer_snapshot) ? $full->customer_snapshot : [];
        $shipping = is_array($full->shipping_address_snapshot) ? $full->shipping_address_snapshot : [];

        return [
            'order' => [
                'id' => $full->id,
                'number' => $full->number,
                'status' => $full->status?->value ?? (string) $full->status,
                'stock_state' => $full->stock_state?->value ?? $full->stock_state,
                'total_price' => (float) $full->total_price,
                'subtotal_price' => (float) $full->subtotal_price,
                'total_shipping' => (float) $full->total_shipping,
                'total_discounts' => (float) $full->total_discounts,
                'discount_code' => $full->discount_code,
                'is_paid' => (bool) $full->is_paid,
                'payment_method' => $full->payment_method?->value ?? $full->payment_method,
                'shipment_method' => $full->shipment_method?->value ?? $full->shipment_method,
                'delivery_date' => $full->delivery_date?->toDateString(),
                'ordered_at' => $full->ordered_at?->toIso8601String() ?? $full->created_at?->toIso8601String(),
                'driver_user_id' => $full->driver_user_id,
                'tracking' => $full->bosta_tracking_number,
                'note' => $full->note,
                'customer' => [
                    'id' => $full->customer_id,
                    'name' => $snapshot['display_name'] ?? $full->name,
                    'email' => $snapshot['email'] ?? null,
                    'phone' => $snapshot['phone'] ?? null,
                ],
                'shipping_city' => $shipping['city'] ?? ($shipping['governorate'] ?? null),
                'items' => $full->items->map(fn ($item) => [
                    'title' => $item->title,
                    'variant_title' => $item->variant_title,
                    'sku' => $item->sku,
                    'quantity' => (int) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                ])->values()->all(),
            ],
        ];
    }
}
