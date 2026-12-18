<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class StorefrontOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'name' => $this->name,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'is_paid' => $this->is_paid,
            'payment_method' => $this->payment_method?->value,
            'payment_method_label' => $this->payment_method?->label(),
            'subtotal_price' => $this->subtotal_price,
            'discount_code' => $this->discount_code,
            'total_discounts' => $this->total_discounts,
            'total_shipping' => $this->total_shipping,
            'total_tax' => $this->total_tax,
            'total_price' => $this->total_price,
            'delivery_date' => $this->delivery_date?->format('Y-m-d'),
            'tracking_number' => $this->bosta_tracking_number,
            'customer' => $this->customer_snapshot,
            'shipping_address' => $this->shipping_address_snapshot,
            'shipping_rate' => $this->shipping_rate_snapshot,
            'items' => $this->relationLoaded('items')
                ? $this->items->map(static fn ($item): array => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_slug' => $item->relationLoaded('variant') ? $item->variant?->product?->slug : null,
                    'variant_id' => $item->variant_id,
                    'title' => $item->title,
                    'variant_title' => $item->variant_title,
                    'sku' => $item->sku,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'line_discount' => $item->line_discount,
                    'line_total' => $item->line_total,
                ])->values()->all()
                : [],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
