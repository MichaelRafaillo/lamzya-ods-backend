<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Cart;
use App\Services\Checkout\AbandonedCheckoutService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Cart
 */
class AbandonedCheckoutResource extends JsonResource
{
    public function __construct($resource, private readonly bool $includeDetail = false)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Cart $cart */
        $cart = $this->resource;

        /** @var AbandonedCheckoutService $service */
        $service = app(AbandonedCheckoutService::class);
        $detail = $service->presentDetail($cart);
        $totals = $detail['totals'];
        $presented = $detail['presented'];

        $region = $cart->regionLabel();
        if ($region === null && is_array($cart->shipping_address)) {
            $territory = $cart->shipping_address['territory_code'] ?? null;
            $region = $territory === 'EG' ? 'Egypt' : $territory;
        }

        $base = [
            'id' => $cart->id,
            'name' => '#'.$cart->id,
            'token' => $cart->token,
            'email' => $cart->email,
            'phone' => $cart->phone,
            'first_name' => $cart->first_name,
            'last_name' => $cart->last_name,
            'customer_name' => $cart->displayName(),
            'customer_id' => $cart->customer_id,
            'customer' => $cart->relationLoaded('customer') && $cart->customer
                ? [
                    'id' => $cart->customer->id,
                    'display_name' => $cart->customer->display_name,
                    'email' => $cart->customer->email,
                    'phone' => $cart->customer->phone,
                    'email_marketing_state' => $cart->customer->email_marketing_state?->value
                        ?? $cart->customer->email_marketing_state,
                    'orders_count' => $cart->customer->orders_count ?? null,
                ]
                : null,
            'shipping_address' => $cart->shipping_address,
            'shipping_rate_id' => $cart->shipping_rate_id,
            'customer_note' => $cart->customer_note,
            'admin_note' => $cart->admin_note,
            'abandoned_at' => $cart->abandoned_at?->toIso8601String(),
            'created_at' => $cart->created_at?->toIso8601String(),
            'updated_at' => $cart->updated_at?->toIso8601String(),
            'recovery_status' => $cart->recovery_status?->value,
            'recovery_status_label' => $cart->recovery_status?->label(),
            'email_status' => $cart->email_status?->value,
            'email_status_label' => $cart->email_status?->label(),
            'recovery_email_sent_at' => $cart->recovery_email_sent_at?->toIso8601String(),
            'completed_order_id' => $cart->completed_order_id,
            'region' => $region ?? '—',
            'items_count' => $cart->items_count ?? $cart->items->count(),
            'total_price' => $totals['total'] ?? null,
            'discount_code' => $cart->discount_code,
        ];

        if ($this->includeDetail) {
            $base['items'] = $presented['items'] ?? [];
            $base['totals'] = $totals;
            $base['source'] = 'Online Store';
            $base['billing_same_as_shipping'] = true;
            $base['marketing'] = $base['customer']['email_marketing_state'] ?? null;
        }

        return $base;
    }
}
