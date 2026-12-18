<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @var array<string, mixed>|null
     */
    private ?array $conversion = null;

    /**
     * @param  array<string, mixed>  $conversion
     */
    public function withConversion(array $conversion): self
    {
        $this->conversion = $conversion;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var OrderStatus $status */
        $status = $this->status;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'name' => $this->name,
            'display_name' => $this->displayLabel(),
            'ordered_at' => $this->ordered_at?->toIso8601String(),
            'customer_id' => $this->customer_id,
            'customer_snapshot' => $this->customer_snapshot,
            'shipping_address_snapshot' => $this->shipping_address_snapshot,
            'shipping_rate_snapshot' => $this->shipping_rate_snapshot,
            'subtotal_price' => $this->subtotal_price,
            'total_discounts' => $this->total_discounts,
            'discount_code' => $this->discount_code,
            'total_shipping' => $this->total_shipping,
            'total_tax' => $this->total_tax,
            'total_price' => $this->total_price,
            'stock_state' => $this->stock_state?->value,
            'status' => $status?->value,
            'status_label' => $status?->label(),
            'is_closed' => $status?->isClosed() ?? false,
            'delivery_date' => $this->delivery_date?->format('Y-m-d'),
            'allowed_status_transitions' => collect($status?->allowedTransitions() ?? [])
                ->map(fn (OrderStatus $next) => [
                    'value' => $next->value,
                    'label' => $next->label(),
                ])
                ->values()
                ->all(),
            'shipment_method' => $this->shipment_method?->value,
            'shipment_method_label' => $this->shipment_method?->label(),
            'assignment_complete' => $this->isAssignmentComplete(),
            'driver_user_id' => $this->driver_user_id,
            'driver' => $this->whenLoaded('driver', fn () => $this->driver ? [
                'id' => $this->driver->id,
                'name' => $this->driver->name,
            ] : null),
            'bosta_delivery_id' => $this->bosta_delivery_id,
            'bosta_tracking_number' => $this->bosta_tracking_number,
            'payment_method' => $this->payment_method?->value,
            'payment_method_label' => $this->payment_method?->label(),
            'is_paid' => (bool) $this->is_paid,
            'bosta_cod_collected' => $this->bosta_cod_collected,
            'feedback_status' => $this->feedback_status?->value,
            'feedback_status_label' => $this->feedback_status?->label(),
            'feedback_note' => $this->feedback_note,
            'note' => $this->note,
            'packaging_note' => $this->packaging_note,
            'shipment_note' => $this->shipment_note,
            'tags' => $this->tags ?? [],
            'inventory_id' => $this->inventory_id,
            'items_count' => $this->whenCounted('items'),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'app_logs' => AppLogResource::collection($this->whenLoaded('visibleAppLogs')),
            'conversion' => $this->when($this->conversion !== null, $this->conversion),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
