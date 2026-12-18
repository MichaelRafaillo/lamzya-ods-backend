<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'display_name' => $this->display_name,
            'email' => $this->email,
            'email_marketing_state' => $this->email_marketing_state?->value,
            'email_marketing_state_label' => $this->email_marketing_state?->label(),
            'phone' => $this->phone,
            'image_url' => $this->image_url,
            'tags' => $this->tags ?? [],
            'default_address_id' => $this->default_address_id,
            'default_address' => new CustomerAddressResource($this->whenLoaded('defaultAddress')),
            'addresses' => CustomerAddressResource::collection($this->whenLoaded('addresses')),
            'orders_count' => $this->whenCounted('orders'),
            'amount_spent' => $this->when(
                array_key_exists('amount_spent', $this->resource->getAttributes()),
                fn () => number_format((float) $this->amount_spent, 2, '.', ''),
            ),
            'last_order' => $this->when(
                $this->relationLoaded('lastOrder'),
                fn () => $this->lastOrder ? $this->presentLastOrder($this->lastOrder) : null,
            ),
            'app_logs' => AppLogResource::collection($this->whenLoaded('visibleAppLogs')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentLastOrder(Order $order): array
    {
        $base = (new OrderResource($order))->resolve();

        $base['items'] = $order->items->map(function (OrderItem $item): array {
            $variantImage = $item->variant?->images?->first();
            $productImage = $item->variant?->product?->images?->first();

            return array_merge((new OrderItemResource($item))->resolve(), [
                'image_url' => $variantImage?->url ?? $productImage?->url,
            ]);
        })->values()->all();

        return $base;
    }
}
