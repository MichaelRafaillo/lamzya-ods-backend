<?php

declare(strict_types=1);

namespace App\Services\Checkout;

use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Enums\OrderStatus;
use App\Enums\OrderStockState;
use App\Enums\ProductStatus;
use App\Enums\VariantStatus;
use App\Jobs\SendOrderConfirmationJob;
use App\Models\Cart;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\ShippingRate;
use App\Services\Analytics\AnalyticsIngestionService;
use App\Services\Cart\CartService;
use App\Services\Orders\OrderInventoryService;
use App\Services\Orders\OrderLifecycleService;
use App\Services\Orders\OrderService;
use App\Services\SalesChannels\Tracking\CommerceEventBus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly ShippingRateService $shippingRates,
        private readonly DiscountService $discountService,
        private readonly OrderService $orderService,
        private readonly OrderInventoryService $orderInventory,
        private readonly OrderLifecycleService $lifecycleService,
        private readonly AnalyticsIngestionService $analyticsIngestion,
        private readonly AbandonedCheckoutService $abandonedCheckouts,
        private readonly CommerceEventBus $commerceEventBus,
    ) {}

    /**
     * @param  array<string, mixed>  $shippingAddress
     * @return array<string, mixed>
     */
    public function summarize(
        ?Customer $customer,
        ?string $cartToken,
        array $shippingAddress,
        ?int $shippingRateId = null,
        ?string $discountCode = null,
    ): array {
        $cart = $this->cartService->resolveCart($customer, $cartToken, createIfMissing: false);

        if (! $cart || $cart->items->isEmpty()) {
            throw ValidationException::withMessages([
                'cart' => ['Your cart is empty.'],
            ]);
        }

        $presented = $this->cartService->present($cart);
        $subtotal = round((float) $presented['subtotal'], 2);
        $stockIssue = $this->orderInventory->fulfillmentIssue($this->variantQuantitiesFor($cart));

        $effectiveDiscountCode = $discountCode !== null
            ? trim($discountCode)
            : (string) ($cart->discount_code ?? '');

        $territory = (string) ($shippingAddress['territory_code'] ?? 'EG');
        $zone = isset($shippingAddress['zone_code']) ? (string) $shippingAddress['zone_code'] : null;

        $eligibleRates = $this->shippingRates->eligibleForAddress($territory, $zone, $subtotal);

        $selectedEntry = null;
        if ($shippingRateId !== null) {
            foreach ($eligibleRates as $entry) {
                if ($entry['rate']->id === $shippingRateId) {
                    $selectedEntry = $entry;
                    break;
                }
            }

            if (! $selectedEntry) {
                throw ValidationException::withMessages([
                    'shipping_rate_id' => ['Selected shipping method is not available for this address.'],
                ]);
            }
        } elseif ($eligibleRates !== []) {
            $selectedEntry = $eligibleRates[0];
        }

        $shippingFee = $selectedEntry ? (float) $selectedEntry['effective_price'] : 0.0;

        $resolved = $this->discountService->resolveForCart(
            $cart,
            $shippingFee,
            $effectiveDiscountCode !== '' ? $effectiveDiscountCode : null,
            customer: $customer,
        );

        if ($discountCode !== null && $resolved['discount_error'] !== null) {
            throw ValidationException::withMessages([
                'discount_code' => [$resolved['discount_error']],
            ]);
        }

        $discountAmount = (float) $resolved['merchandise_discount'];
        $shippingDiscount = (float) $resolved['shipping_discount'];
        $payableShipping = round(max(0.0, $shippingFee - $shippingDiscount), 2);
        $appliedDiscountCode = collect($resolved['applied'])
            ->first(static fn (array $row): bool => filled($row['code'] ?? null))['code'] ?? null;
        $discountError = $resolved['discount_error'];
        $totalPrice = round(max(0.0, $subtotal - $discountAmount) + $payableShipping, 2);

        return [
            'cart' => array_merge($presented, [
                'applied_discounts' => $resolved['applied'],
                'shipping_discount' => number_format($shippingDiscount, 2, '.', ''),
            ]),
            'shipping_rates' => array_map(
                static fn (array $entry): array => self::formatRateOption($entry['rate'], $entry['effective_price'], $entry['is_free']),
                $eligibleRates,
            ),
            'selected_shipping_rate' => $selectedEntry
                ? self::formatRateOption($selectedEntry['rate'], $selectedEntry['effective_price'], $selectedEntry['is_free'])
                : null,
            'totals' => [
                'subtotal' => number_format($subtotal, 2, '.', ''),
                'discount_code' => $appliedDiscountCode,
                'discount_amount' => number_format($discountAmount, 2, '.', ''),
                'shipping_discount' => number_format($shippingDiscount, 2, '.', ''),
                'applied_discounts' => $resolved['applied'],
                'discount_error' => $discountError,
                'shipping' => number_format($payableShipping, 2, '.', ''),
                'shipping_before_discount' => number_format($shippingFee, 2, '.', ''),
                'tax' => '0.00',
                'total' => number_format($totalPrice, 2, '.', ''),
            ],
            'stock_issue' => $stockIssue,
            'ready_to_place_order' => (bool) $presented['all_items_in_stock']
                && $stockIssue === null
                && $selectedEntry !== null,
        ];
    }

    /**
     * @return array<int, int> [variant_id => quantity]
     */
    private function variantQuantitiesFor(Cart $cart): array
    {
        $quantities = [];

        foreach ($cart->items as $item) {
            $variantId = (int) $item->variant_id;
            $quantities[$variantId] = ($quantities[$variantId] ?? 0) + (int) $item->quantity;
        }

        return $quantities;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function placeOrder(?Customer $customer, ?string $cartToken, array $payload): Order
    {
        return DB::transaction(function () use ($customer, $cartToken, $payload): Order {
            $cart = $this->cartService->resolveCart($customer, $cartToken, createIfMissing: false);

            if (! $cart || $cart->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty.'],
                ]);
            }

            $cart->loadMissing(['items.variant.product']);

            $lineDrafts = [];
            $variantQuantities = [];
            $subtotal = 0.0;

            foreach ($cart->items as $cartItem) {
                $variant = $cartItem->variant;
                $product = $variant?->product;

                if (
                    ! $variant
                    || $variant->status !== VariantStatus::Active
                    || ! $product
                    || $product->status !== ProductStatus::Active
                ) {
                    throw ValidationException::withMessages([
                        'cart' => ['One or more items in your cart are no longer available.'],
                    ]);
                }

                $qty = max(1, (int) $cartItem->quantity);
                $unitPrice = round((float) $variant->selling_price, 2);
                $grossLine = round($unitPrice * $qty, 2);

                $subtotal += $grossLine;
                $variantQuantities[$variant->id] = ($variantQuantities[$variant->id] ?? 0) + $qty;

                $lineDrafts[] = [
                    'product_id' => $product->id,
                    'variant_id' => $variant->id,
                    'title' => $product->name,
                    'variant_title' => $variant->title,
                    'sku' => $variant->sku,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'gross_line' => $grossLine,
                ];
            }

            $subtotal = round($subtotal, 2);

            $rawDiscountCode = array_key_exists('discount_code', $payload) && $payload['discount_code'] !== null
                ? trim((string) $payload['discount_code'])
                : trim((string) ($cart->discount_code ?? ''));

            $shippingAddress = $this->resolveShippingAddress($customer, $payload);
            $territory = (string) ($shippingAddress['territory_code'] ?? 'EG');
            $zone = isset($shippingAddress['zone_code']) ? (string) $shippingAddress['zone_code'] : null;

            $eligibleRates = $this->shippingRates->eligibleForAddress($territory, $zone, $subtotal);
            $shippingRateId = (int) $payload['shipping_rate_id'];

            $selectedRateEntry = null;
            foreach ($eligibleRates as $entry) {
                if ($entry['rate']->id === $shippingRateId) {
                    $selectedRateEntry = $entry;
                    break;
                }
            }

            if (! $selectedRateEntry) {
                throw ValidationException::withMessages([
                    'shipping_rate_id' => ['Selected shipping method is not available for this address.'],
                ]);
            }

            /** @var ShippingRate $shippingRate */
            $shippingRate = $selectedRateEntry['rate'];
            $shippingFee = (float) $selectedRateEntry['effective_price'];

            $resolvedCustomer = $this->resolveOrCreateCustomer($customer, $payload, $shippingAddress);

            $resolved = $this->discountService->resolveForLineDrafts(
                array_map(static function (array $draft, int $index): array {
                    return array_merge($draft, ['key' => (string) $index]);
                }, $lineDrafts, array_keys($lineDrafts)),
                $shippingFee,
                $rawDiscountCode !== '' ? $rawDiscountCode : null,
                lockForUpdate: true,
                customer: $resolvedCustomer,
            );

            if ($rawDiscountCode !== '' && $resolved['discount_error'] !== null) {
                throw ValidationException::withMessages([
                    'discount_code' => [$resolved['discount_error']],
                ]);
            }

            $discountAmount = (float) $resolved['merchandise_discount'];
            $shippingDiscount = (float) $resolved['shipping_discount'];
            $payableShipping = round(max(0.0, $shippingFee - $shippingDiscount), 2);
            $appliedDiscountCode = collect($resolved['applied'])
                ->first(static fn (array $row): bool => filled($row['code'] ?? null))['code'] ?? null;

            foreach ($resolved['discounts'] as $appliedDiscount) {
                $appliedDiscount->increment('used_count');
            }

            $resolvedPaymentMethod = $this->resolveOrderPaymentMethod(
                (string) ($payload['payment_method'] ?? 'cod'),
                $shippingRate->shipment_method,
            );

            $warehouse = $this->orderInventory->selectStorefrontInventory($variantQuantities);
            $orderNumber = $this->orderService->nextNumber();
            $totalPrice = round(max(0.0, $subtotal - $discountAmount) + $payableShipping, 2);

            $order = Order::query()->create([
                'number' => $orderNumber,
                'name' => '#'.$orderNumber,
                'customer_id' => $resolvedCustomer->id,
                'customer_snapshot' => [
                    'first_name' => $resolvedCustomer->first_name,
                    'last_name' => $resolvedCustomer->last_name,
                    'email' => $resolvedCustomer->email,
                    'phone' => $resolvedCustomer->phone,
                    'display_name' => $resolvedCustomer->display_name,
                ],
                'shipping_address_snapshot' => $this->orderService->normalizeAddressSnapshot($shippingAddress),
                'shipping_rate_snapshot' => self::formatRateOption($shippingRate, $payableShipping, $payableShipping <= 0.0),
                'subtotal_price' => $subtotal,
                'total_discounts' => $discountAmount,
                'discount_code' => $appliedDiscountCode,
                'total_shipping' => $payableShipping,
                'total_tax' => 0.0,
                'total_price' => $totalPrice,
                'status' => OrderStatus::New->value,
                'stock_state' => OrderStockState::None->value,
                'shipment_method' => $shippingRate->shipment_method->value,
                'payment_method' => $resolvedPaymentMethod->value,
                'is_paid' => false,
                'bosta_cod_collected' => $resolvedPaymentMethod === OrderPaymentMethod::BostaCod ? false : null,
                'note' => filled($payload['note'] ?? null) ? trim((string) $payload['note']) : null,
                'inventory_id' => $warehouse->id,
                'guest_token' => Str::random(48),
                'ordered_at' => now(),
            ]);

            foreach ($lineDrafts as $index => $draft) {
                $lineDiscount = (float) ($resolved['line_allocations'][(string) $index] ?? 0.0);
                $lineTotal = round(max(0.0, $draft['gross_line'] - $lineDiscount), 2);

                $order->items()->create([
                    'product_id' => $draft['product_id'],
                    'variant_id' => $draft['variant_id'],
                    'title' => $draft['title'],
                    'variant_title' => $draft['variant_title'],
                    'sku' => $draft['sku'],
                    'quantity' => $draft['quantity'],
                    'unit_price' => $draft['unit_price'],
                    'line_discount' => $lineDiscount,
                    'line_total' => $lineTotal,
                ]);
            }

            $this->orderInventory->reserveForOrder($order);
            $this->lifecycleService->recordStatusLog($order, null, OrderStatus::New, null, 'Placed via storefront checkout');
            $this->abandonedCheckouts->markRecovered($cart, $order);
            $this->cartService->clear($cart);

            SendOrderConfirmationJob::dispatch($order->id);
            \App\Jobs\ReconcileCustomerSegmentsJob::dispatch();

            $refreshed = $order->refresh()->load(['items.variant.product', 'customer']);

            $this->analyticsIngestion->recordPurchase(
                $refreshed,
                isset($payload['analytics_visitor_id']) ? (string) $payload['analytics_visitor_id'] : null,
                isset($payload['analytics_session_id']) ? (string) $payload['analytics_session_id'] : null,
                $cartToken,
            );

            $purchaseEventId = isset($payload['analytics_event_id'])
                ? (string) $payload['analytics_event_id']
                : null;
            $this->commerceEventBus->emitPurchase($refreshed, $purchaseEventId);

            return $refreshed;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function resolveShippingAddress(?Customer $customer, array $payload): array
    {
        if (! empty($payload['address_id']) && $customer !== null) {
            /** @var CustomerAddress|null $saved */
            $saved = CustomerAddress::query()
                ->where('customer_id', $customer->id)
                ->whereKey((int) $payload['address_id'])
                ->first();

            if (! $saved) {
                throw ValidationException::withMessages([
                    'address_id' => ['Selected shipping address was not found in your account.'],
                ]);
            }

            return [
                'first_name' => $saved->first_name ?: $customer->first_name,
                'last_name' => $saved->last_name ?: $customer->last_name,
                'company' => $saved->company,
                'address1' => $saved->address1,
                'address2' => $saved->address2,
                'city' => $saved->city,
                'province' => $saved->province,
                'zip' => $saved->zip,
                'territory_code' => $saved->territory_code ?: 'EG',
                'zone_code' => $saved->zone_code,
                'country' => $saved->country ?: 'Egypt',
                'phone' => $saved->phone_number ?: $customer->phone,
            ];
        }

        $address = is_array($payload['shipping_address'] ?? null) ? $payload['shipping_address'] : [];

        return [
            'first_name' => $address['first_name'] ?? $payload['first_name'] ?? $customer?->first_name,
            'last_name' => $address['last_name'] ?? $payload['last_name'] ?? $customer?->last_name,
            'company' => $address['company'] ?? null,
            'address1' => $address['address1'] ?? null,
            'address2' => $address['address2'] ?? null,
            'city' => $address['city'] ?? null,
            'province' => $address['province'] ?? null,
            'zip' => $address['zip'] ?? null,
            'territory_code' => strtoupper(trim((string) ($address['territory_code'] ?? 'EG'))),
            'zone_code' => filled($address['zone_code'] ?? null) ? strtoupper(trim((string) $address['zone_code'])) : null,
            'country' => $address['country'] ?? 'Egypt',
            'phone' => $address['phone'] ?? $payload['phone'] ?? $customer?->phone,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $shippingAddress
     */
    private function resolveOrCreateCustomer(?Customer $authenticated, array $payload, array $shippingAddress): Customer
    {
        if ($authenticated !== null) {
            if (! empty($payload['save_address']) && empty($payload['address_id']) && ! empty($shippingAddress['address1'])) {
                $hasDefault = $authenticated->addresses()->where('is_default', true)->exists();
                $address = $authenticated->addresses()->create([
                    'first_name' => $shippingAddress['first_name'] ?? $authenticated->first_name,
                    'last_name' => $shippingAddress['last_name'] ?? $authenticated->last_name,
                    'company' => $shippingAddress['company'] ?? null,
                    'address1' => $shippingAddress['address1'],
                    'address2' => $shippingAddress['address2'] ?? null,
                    'city' => $shippingAddress['city'] ?? null,
                    'province' => $shippingAddress['province'] ?? null,
                    'zip' => $shippingAddress['zip'] ?? null,
                    'territory_code' => $shippingAddress['territory_code'] ?? 'EG',
                    'zone_code' => $shippingAddress['zone_code'] ?? null,
                    'country' => $shippingAddress['country'] ?? 'Egypt',
                    'phone_number' => $shippingAddress['phone'] ?? $authenticated->phone,
                    'is_default' => ! $hasDefault,
                ]);

                if ($address->is_default) {
                    $authenticated->update(['default_address_id' => $address->id]);
                }
            }

            return $authenticated->refresh();
        }

        $contact = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];
        $email = filled($contact['email'] ?? $payload['email'] ?? null)
            ? strtolower(trim((string) ($contact['email'] ?? $payload['email'])))
            : null;
        $phone = filled($contact['phone'] ?? $payload['phone'] ?? $shippingAddress['phone'] ?? null)
            ? trim((string) ($contact['phone'] ?? $payload['phone'] ?? $shippingAddress['phone']))
            : null;
        $firstName = trim((string) ($contact['first_name'] ?? $shippingAddress['first_name'] ?? 'Guest'));
        $lastName = trim((string) ($contact['last_name'] ?? $shippingAddress['last_name'] ?? ''));

        $existing = null;
        if ($email !== null) {
            $existing = Customer::query()->where('email', $email)->first();
        }
        if (! $existing && $phone !== null) {
            $existing = Customer::query()->where('phone', $phone)->first();
        }

        if ($existing) {
            $updates = [];
            if (blank($existing->phone) && $phone !== null) {
                $updates['phone'] = $phone;
            }
            if (blank($existing->first_name) && $firstName !== '') {
                $updates['first_name'] = $firstName;
            }
            if (blank($existing->last_name) && $lastName !== '') {
                $updates['last_name'] = $lastName;
            }
            if ($updates !== []) {
                $existing->update($updates);
            }

            return $existing->refresh();
        }

        $displayName = trim($firstName.' '.$lastName) ?: ($email ?? $phone ?? 'Guest Customer');

        return Customer::query()->create([
            'first_name' => $firstName ?: null,
            'last_name' => $lastName ?: null,
            'display_name' => $displayName,
            'email' => $email,
            'phone' => $phone,
            'number_of_orders' => 0,
            'amount_spent' => 0,
            'currency_code' => 'EGP',
        ]);
    }

    private function resolveOrderPaymentMethod(string $choice, OrderShipmentMethod $shipmentMethod): OrderPaymentMethod
    {
        $normalized = strtolower(trim($choice));

        if ($normalized === 'cod' || $normalized === 'cash_on_delivery' || $normalized === 'cash') {
            return $shipmentMethod === OrderShipmentMethod::Bosta
                ? OrderPaymentMethod::BostaCod
                : OrderPaymentMethod::Cash;
        }

        if ($normalized === 'instapay') {
            if ($shipmentMethod !== OrderShipmentMethod::InHouse) {
                throw ValidationException::withMessages([
                    'payment_method' => ['InstaPay is currently available for in-house delivery rates only.'],
                ]);
            }

            return OrderPaymentMethod::Instapay;
        }

        throw ValidationException::withMessages([
            'payment_method' => ['Unsupported storefront payment method.'],
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $lineDrafts
     * @return list<float>
     */
    private function allocateLineDiscounts(array $lineDrafts, float $subtotal, float $discountAmount): array
    {
        $count = count($lineDrafts);
        if ($count === 0) {
            return [];
        }

        if ($discountAmount <= 0.0 || $subtotal <= 0.0) {
            return array_fill(0, $count, 0.0);
        }

        $allocated = [];
        $running = 0.0;

        foreach ($lineDrafts as $index => $draft) {
            if ($index === $count - 1) {
                $share = round(max(0.0, $discountAmount - $running), 2);
            } else {
                $share = round($discountAmount * ($draft['gross_line'] / $subtotal), 2);
                $running = round($running + $share, 2);
            }

            $allocated[] = min($share, (float) $draft['gross_line']);
        }

        return $allocated;
    }

    /**
     * @return array<string, mixed>
     */
    public static function formatRateOption(ShippingRate $rate, float $effectivePrice, bool $isFree): array
    {
        return [
            'id' => $rate->id,
            'code' => $rate->code,
            'name' => $rate->name,
            'shipment_method' => $rate->shipment_method?->value,
            'base_price' => number_format((float) $rate->price, 2, '.', ''),
            'price' => number_format($effectivePrice, 2, '.', ''),
            'is_free' => $isFree,
            'free_shipping_threshold' => $rate->free_shipping_threshold !== null
                ? number_format((float) $rate->free_shipping_threshold, 2, '.', '')
                : null,
            'estimated_days_min' => $rate->estimated_days_min,
            'estimated_days_max' => $rate->estimated_days_max,
        ];
    }
}
