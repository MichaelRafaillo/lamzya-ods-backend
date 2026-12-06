<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Admin\AppLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        private readonly OrderQueryService $queryService,
        private readonly OrderFulfillmentValidator $validator,
        private readonly OrderLifecycleService $lifecycleService,
        private readonly AppLogService $appLogs,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters = [], ?User $actor = null): LengthAwarePaginator
    {
        return $this->queryService->list($filters, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function assignmentStats(string $deliveryDate, ?User $actor = null): array
    {
        return $this->queryService->assignmentStats($deliveryDate, $actor);
    }

    public function loadFull(Order $order): Order
    {
        return $this->queryService->loadFull($order);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $actor = null): Order
    {
        return DB::transaction(function () use ($data, $actor): Order {
            $this->validator->assertShipmentPaymentRules($data);

            $number = $this->nextNumber();
            $attributes = $this->orderAttributes($data);
            unset($attributes['feedback_status'], $attributes['feedback_note']);
            $attributes = $this->validator->normalizePaymentState($attributes);
            $attributes['number'] = $number;
            $attributes['name'] = '#'.$number;
            $attributes['status'] = OrderStatus::New->value;
            $attributes['customer_snapshot'] = $this->buildCustomerSnapshot($data);
            $attributes['shipping_address_snapshot'] = $this->normalizeAddressSnapshot(
                $data['shipping_address'] ?? $data['shipping_address_snapshot'] ?? null,
            );

            $order = Order::query()->create($attributes);
            $this->syncItems($order, $data['items'] ?? []);
            $this->recalculateTotals($order, $data);

            $this->lifecycleService->recordStatusLog($order, null, OrderStatus::New, $actor, 'Order created');

            return $this->loadFull($order->refresh());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Order $order, array $data): Order
    {
        return DB::transaction(function () use ($order, $data): Order {
            $changingFeedback = array_key_exists('feedback_status', $data)
                || array_key_exists('feedback_note', $data);

            if ($changingFeedback && ! $order->status->isClosed()) {
                throw ValidationException::withMessages([
                    'feedback_status' => ['Feedback can only be set after the order is closed.'],
                ]);
            }

            $merged = array_merge([
                'shipment_method' => $order->shipment_method?->value,
                'payment_method' => $order->payment_method?->value,
                'driver_user_id' => $order->driver_user_id,
                'bosta_cod_collected' => $order->bosta_cod_collected,
                'is_paid' => $order->is_paid,
            ], Arr::only($data, [
                'shipment_method',
                'payment_method',
                'driver_user_id',
                'bosta_cod_collected',
                'is_paid',
            ]));

            $this->validator->assertShipmentPaymentRules($merged, $order->status);

            $wasPaid = (bool) $order->is_paid;
            $attributes = $this->orderAttributes($data);

            if (array_key_exists('customer_id', $data) || array_key_exists('customer_snapshot', $data)) {
                $attributes['customer_snapshot'] = $this->buildCustomerSnapshot(array_merge(
                    ['customer_id' => $data['customer_id'] ?? $order->customer_id],
                    $data,
                ));
            }

            if (array_key_exists('shipping_address', $data) || array_key_exists('shipping_address_snapshot', $data)) {
                $attributes['shipping_address_snapshot'] = $this->normalizeAddressSnapshot(
                    $data['shipping_address'] ?? $data['shipping_address_snapshot'] ?? null,
                );
            }

            if (
                array_key_exists('payment_method', $attributes)
                || array_key_exists('is_paid', $attributes)
                || array_key_exists('bosta_cod_collected', $attributes)
            ) {
                $attributes = $this->validator->normalizePaymentState($attributes, $order);
            }

            $order->update($attributes);

            if (array_key_exists('items', $data)) {
                $this->syncItems($order, $data['items'] ?? []);
            }

            $this->recalculateTotals($order, $data);

            $order->refresh();
            if ((bool) $order->is_paid !== $wasPaid) {
                $this->appLogs->info(
                    $order,
                    $order->is_paid ? 'Payment marked as paid' : 'Payment marked as unpaid',
                );
            } else {
                $this->appLogs->info(
                    $order,
                    $this->orderUpdateTitle($data),
                    $this->orderUpdateDescription($data),
                );
            }

            return $this->loadFull($order);
        });
    }

    /**
     * @param  array{feedback_status: string, feedback_note?: string|null}  $data
     */
    public function updateFeedback(Order $order, array $data): Order
    {
        return $this->lifecycleService->updateFeedback($order, $data);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function transitionStatus(
        Order $order,
        OrderStatus $to,
        User $actor,
        ?string $note = null,
        array $payload = [],
    ): Order {
        return $this->lifecycleService->transitionStatus($order, $to, $actor, $note, $payload);
    }

    /**
     * @param  list<int|string>  $orderIds
     * @param  array<string, mixed>  $payload
     * @return list<Order>
     */
    public function bulkTransitionStatus(
        array $orderIds,
        OrderStatus $to,
        User $actor,
        ?string $note = null,
        array $payload = [],
    ): array {
        return $this->lifecycleService->bulkTransitionStatus($orderIds, $to, $actor, $note, $payload);
    }

    public function delete(Order $order, ?User $actor = null): void
    {
        $this->lifecycleService->delete($order, $actor);
    }

    public function addComment(Order $order, string $description, User $actor): Order
    {
        return $this->lifecycleService->addComment($order, $description, $actor);
    }

    public function nextNumber(): int
    {
        $max = (int) Order::query()->lockForUpdate()->max('number');

        return max(1000, $max + 1);
    }

    /**
     * @param  array<string, mixed>|null  $address
     * @return array<string, mixed>|null
     */
    public function normalizeAddressSnapshot(?array $address): ?array
    {
        if ($address === null) {
            return null;
        }

        $territory = $address['territory_code'] ?? null;
        $zone = $address['zone_code'] ?? null;

        return [
            'first_name' => $address['first_name'] ?? null,
            'last_name' => $address['last_name'] ?? null,
            'company' => $address['company'] ?? null,
            'address1' => $address['address1'] ?? null,
            'address2' => $address['address2'] ?? null,
            'city' => $address['city'] ?? null,
            'province' => $address['province'] ?? null,
            'zip' => $address['zip'] ?? null,
            'territory_code' => filled($territory) ? strtoupper((string) $territory) : null,
            'zone_code' => filled($zone) ? strtoupper((string) $zone) : null,
            'country' => $address['country'] ?? null,
            'phone' => $address['phone'] ?? $address['phone_number'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function orderAttributes(array $data): array
    {
        $attributes = Arr::only($data, [
            'shopify_gid',
            'shopify_order_number',
            'shopify_ordered_at',
            'customer_id',
            'shipping_rate_snapshot',
            'subtotal_price',
            'total_discounts',
            'discount_code',
            'total_shipping',
            'total_tax',
            'total_price',
            'delivery_date',
            'shipment_method',
            'driver_user_id',
            'bosta_delivery_id',
            'bosta_tracking_number',
            'payment_method',
            'is_paid',
            'bosta_cod_collected',
            'feedback_status',
            'feedback_note',
            'note',
            'packaging_note',
            'shipment_note',
            'tags',
            'inventory_id',
        ]);

        foreach (['shopify_gid', 'shopify_order_number', 'shopify_ordered_at', 'bosta_delivery_id', 'bosta_tracking_number', 'note', 'packaging_note', 'shipment_note', 'feedback_note', 'discount_code'] as $nullable) {
            if (array_key_exists($nullable, $attributes) && $attributes[$nullable] === '') {
                $attributes[$nullable] = null;
            }
        }

        if (array_key_exists('tags', $attributes)) {
            $tags = $attributes['tags'] ?? [];
            if (is_string($tags)) {
                $tags = array_filter(array_map('trim', explode(',', $tags)));
            }
            $attributes['tags'] = array_values(array_unique(array_filter(
                array_map(fn ($tag) => is_string($tag) ? trim($tag) : '', (array) $tags),
                fn (string $tag): bool => $tag !== '',
            )));
        }

        if (($attributes['shipment_method'] ?? null) !== OrderShipmentMethod::InHouse->value
            && array_key_exists('shipment_method', $attributes)
        ) {
            $attributes['driver_user_id'] = $attributes['driver_user_id'] ?? null;
            if (($attributes['shipment_method'] ?? null) === OrderShipmentMethod::Bosta->value) {
                $attributes['driver_user_id'] = null;
            }
        }

        if (($attributes['payment_method'] ?? null) !== OrderPaymentMethod::BostaCod->value
            && array_key_exists('payment_method', $attributes)
        ) {
            $attributes['bosta_cod_collected'] = null;
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function buildCustomerSnapshot(array $data): array
    {
        if (! empty($data['customer_snapshot']) && is_array($data['customer_snapshot'])) {
            return $this->normalizeCustomerSnapshot($data['customer_snapshot']);
        }

        if (! empty($data['customer_id'])) {
            /** @var Customer $customer */
            $customer = Customer::query()->findOrFail((int) $data['customer_id']);

            return [
                'first_name' => $customer->first_name,
                'last_name' => $customer->last_name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'display_name' => $customer->display_name,
            ];
        }

        return $this->normalizeCustomerSnapshot([]);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function normalizeCustomerSnapshot(array $snapshot): array
    {
        $first = $snapshot['first_name'] ?? null;
        $last = $snapshot['last_name'] ?? null;
        $display = $snapshot['display_name'] ?? null;

        if (blank($display)) {
            $display = trim(implode(' ', array_filter([(string) $first, (string) $last]))) ?: ($snapshot['email'] ?? $snapshot['phone'] ?? null);
        }

        return [
            'first_name' => $first,
            'last_name' => $last,
            'email' => $snapshot['email'] ?? null,
            'phone' => $snapshot['phone'] ?? null,
            'display_name' => $display,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function syncItems(Order $order, array $items): void
    {
        $order->items()->delete();

        foreach ($items as $itemData) {
            if (! is_array($itemData)) {
                continue;
            }

            $variant = null;
            if (! empty($itemData['variant_id'])) {
                $variant = ProductVariant::query()->with('product')->find((int) $itemData['variant_id']);
            }

            $quantity = max(1, (int) ($itemData['quantity'] ?? 1));
            $unitPrice = (float) ($itemData['unit_price'] ?? $variant?->selling_price ?? 0);
            $lineDiscount = (float) ($itemData['line_discount'] ?? 0);
            $lineTotal = array_key_exists('line_total', $itemData)
                ? (float) $itemData['line_total']
                : max(0, ($unitPrice * $quantity) - $lineDiscount);

            $title = $itemData['title'] ?? $variant?->product?->name ?? $variant?->title ?? 'Item';
            $variantTitle = $itemData['variant_title'] ?? $variant?->title;

            $order->items()->create([
                'product_id' => $itemData['product_id'] ?? $variant?->product_id,
                'variant_id' => $variant?->id,
                'shopify_line_item_gid' => ($itemData['shopify_line_item_gid'] ?? '') ?: null,
                'title' => $title,
                'variant_title' => $variantTitle,
                'sku' => $itemData['sku'] ?? $variant?->sku,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_discount' => $lineDiscount,
                'line_total' => $lineTotal,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recalculateTotals(Order $order, array $data): void
    {
        $order->load('items');

        $subtotal = (float) $order->items->sum(fn (OrderItem $item) => (float) $item->unit_price * $item->quantity);
        $itemDiscounts = (float) $order->items->sum('line_discount');
        $totalDiscounts = array_key_exists('total_discounts', $data)
            ? (float) $data['total_discounts']
            : $itemDiscounts;
        $totalShipping = (float) ($data['total_shipping'] ?? $order->total_shipping ?? 0);
        $totalTax = (float) ($data['total_tax'] ?? $order->total_tax ?? 0);
        $lineTotals = (float) $order->items->sum('line_total');
        $totalPrice = array_key_exists('total_price', $data)
            ? (float) $data['total_price']
            : max(0, $lineTotals + $totalShipping + $totalTax);

        $order->update([
            'subtotal_price' => array_key_exists('subtotal_price', $data) ? (float) $data['subtotal_price'] : $subtotal,
            'total_discounts' => $totalDiscounts,
            'total_shipping' => $totalShipping,
            'total_tax' => $totalTax,
            'total_price' => $totalPrice,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function orderUpdateTitle(array $data): string
    {
        if (array_key_exists('shipping_address', $data) || array_key_exists('shipping_address_snapshot', $data)) {
            return 'Shipping details updated';
        }

        if (
            array_key_exists('shipment_method', $data)
            || array_key_exists('driver_user_id', $data)
            || array_key_exists('delivery_date', $data)
            || array_key_exists('packaging_note', $data)
            || array_key_exists('shipment_note', $data)
            || array_key_exists('bosta_delivery_id', $data)
            || array_key_exists('bosta_tracking_number', $data)
        ) {
            return 'Fulfillment details updated';
        }

        if (
            array_key_exists('payment_method', $data)
            || array_key_exists('bosta_cod_collected', $data)
            || array_key_exists('is_paid', $data)
        ) {
            return 'Payment details updated';
        }

        if (array_key_exists('note', $data) || array_key_exists('tags', $data)) {
            return 'Notes updated';
        }

        if (array_key_exists('items', $data)) {
            return 'Order items updated';
        }

        return 'Order updated';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function orderUpdateDescription(array $data): ?string
    {
        $parts = [];

        if (array_key_exists('shipment_note', $data) && filled($data['shipment_note'])) {
            $parts[] = 'Shipment note: '.$data['shipment_note'];
        }
        if (array_key_exists('packaging_note', $data) && filled($data['packaging_note'])) {
            $parts[] = 'Packaging note: '.$data['packaging_note'];
        }
        if (array_key_exists('note', $data) && filled($data['note'])) {
            $parts[] = 'Merchant note: '.$data['note'];
        }

        return $parts === [] ? null : implode(' | ', $parts);
    }
}
