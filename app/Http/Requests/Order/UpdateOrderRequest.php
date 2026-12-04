<?php

declare(strict_types=1);

namespace App\Http\Requests\Order;

use App\Enums\OrderFeedbackStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Order $order */
        $order = $this->route('order');

        return $this->user()?->can('update', $order) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Order $order */
        $order = $this->route('order');

        return [
            'shopify_gid' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('orders', 'shopify_gid')->ignore($order->id),
            ],
            'shopify_order_number' => ['nullable', 'string', 'max:100'],
            'shopify_ordered_at' => ['nullable', 'date'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_snapshot' => ['nullable', 'array'],
            'customer_snapshot.first_name' => ['nullable', 'string', 'max:255'],
            'customer_snapshot.last_name' => ['nullable', 'string', 'max:255'],
            'customer_snapshot.email' => ['nullable', 'email', 'max:255'],
            'customer_snapshot.phone' => ['nullable', 'string', 'max:50'],
            'customer_snapshot.display_name' => ['nullable', 'string', 'max:255'],
            'shipping_address' => ['nullable', 'array'],
            'shipping_address.first_name' => ['nullable', 'string', 'max:255'],
            'shipping_address.last_name' => ['nullable', 'string', 'max:255'],
            'shipping_address.company' => ['nullable', 'string', 'max:255'],
            'shipping_address.address1' => ['nullable', 'string', 'max:255'],
            'shipping_address.address2' => ['nullable', 'string', 'max:255'],
            'shipping_address.city' => ['nullable', 'string', 'max:255'],
            'shipping_address.province' => ['nullable', 'string', 'max:255'],
            'shipping_address.zip' => ['nullable', 'string', 'max:50'],
            'shipping_address.territory_code' => ['nullable', 'string', 'max:3'],
            'shipping_address.zone_code' => ['nullable', 'string', 'max:10'],
            'shipping_address.country' => ['nullable', 'string', 'max:255'],
            'shipping_address.phone' => ['nullable', 'string', 'max:50'],
            'subtotal_price' => ['nullable', 'numeric', 'min:0'],
            'total_discounts' => ['nullable', 'numeric', 'min:0'],
            'total_shipping' => ['nullable', 'numeric', 'min:0'],
            'total_tax' => ['nullable', 'numeric', 'min:0'],
            'total_price' => ['nullable', 'numeric', 'min:0'],
            'delivery_date' => ['nullable', 'date'],
            'shipment_method' => ['nullable', Rule::enum(OrderShipmentMethod::class)],
            'driver_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'bosta_delivery_id' => ['nullable', 'string', 'max:255'],
            'bosta_tracking_number' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['nullable', Rule::enum(OrderPaymentMethod::class)],
            'is_paid' => ['nullable', 'boolean'],
            'bosta_cod_collected' => ['nullable', 'boolean'],
            'feedback_status' => ['nullable', Rule::enum(OrderFeedbackStatus::class)],
            'feedback_note' => ['nullable', 'string'],
            'note' => ['nullable', 'string'],
            'packaging_note' => ['nullable', 'string'],
            'shipment_note' => ['nullable', 'string'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:100'],
            'inventory_id' => ['nullable', 'integer', 'exists:inventories,id'],
            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
            'items.*.shopify_line_item_gid' => ['nullable', 'string', 'max:255'],
            'items.*.title' => ['nullable', 'string', 'max:255'],
            'items.*.variant_title' => ['nullable', 'string', 'max:255'],
            'items.*.sku' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.line_discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.line_total' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
