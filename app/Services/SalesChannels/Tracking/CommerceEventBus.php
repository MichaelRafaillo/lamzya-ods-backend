<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Tracking;

use App\Enums\AnalyticsEventType;
use App\Jobs\DeliverChannelEventJob;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesChannelConnection;
use App\Models\SalesChannelEventDelivery;
use App\Models\SalesChannelTrackingConfig;
use Illuminate\Support\Str;

class CommerceEventBus
{
    /**
     * Dispatch a commerce event to all connected channels that have CAPI enabled.
     *
     * @param  array<string, mixed>  $event  Must include 'event_name' and event-specific data.
     * @param  string|null  $eventId  Shared event ID for deduplication across channels.
     */
    public function dispatch(array $event, ?string $eventId = null): void
    {
        $eventId = $eventId ?? (string) Str::uuid();
        $eventName = (string) ($event['event_name'] ?? 'Unknown');
        $event['event_id'] = $eventId;
        $event['event_time'] = $event['event_time'] ?? now()->unix();

        $connections = SalesChannelConnection::query()
            ->where('status', 'connected')
            ->whereHas('trackingConfig', function ($q) use ($eventName): void {
                $q->where('capi_enabled', true);
                // Only send if event toggle is enabled (or toggles list is empty = all enabled)
            })
            ->with(['trackingConfig', 'provider'])
            ->get();

        foreach ($connections as $connection) {
            $config = $connection->trackingConfig;

            if (! $this->isEventEnabled($config, $eventName)) {
                continue;
            }

            // channel = delivery surface (server CAPI vs browser pixel), not provider key
            $deliveryChannel = 'server';

            // Deduplication check
            $exists = SalesChannelEventDelivery::query()
                ->where('connection_id', $connection->id)
                ->where('event_id', $eventId)
                ->where('channel', $deliveryChannel)
                ->exists();

            if ($exists) {
                continue;
            }

            // Create delivery record first
            $delivery = SalesChannelEventDelivery::query()->create([
                'connection_id' => $connection->id,
                'event_id' => $eventId,
                'event_name' => $eventName,
                'channel' => $deliveryChannel,
                'status' => 'pending',
                'attempts' => 0,
                'payload' => $event,
            ]);

            DeliverChannelEventJob::dispatch($delivery->id)
                ->afterCommit();
        }
    }

    /**
     * Build and dispatch a Purchase event from an order.
     *
     * @param  \App\Models\Order  $order
     */
    public function emitPurchase($order, ?string $eventId = null): void
    {
        $eventId = $eventId ?? (string) Str::uuid();

        $contents = [];
        if ($order->relationLoaded('items')) {
            foreach ($order->items as $item) {
                $contents[] = [
                    'id' => $item->sku ?? ('product-' . $item->product_id),
                    'quantity' => (int) $item->quantity,
                    'item_price' => (float) $item->unit_price,
                ];
            }
        }

        $this->dispatch([
            'event_name' => 'Purchase',
            'event_source_url' => rtrim((string) config('sales_channels.storefront_url'), '/') . '/checkout',
            'action_source' => 'website',
            'custom_data' => [
                'currency' => (string) config('sales_channels.currency', 'EGP'),
                'value' => (float) $order->total_price,
                'order_id' => $order->number,
                'contents' => $contents,
                'content_type' => 'product',
                'num_items' => collect($contents)->sum('quantity'),
            ],
            'user_data' => array_filter([
                'em' => $order->customer?->email ? [hash('sha256', strtolower(trim($order->customer->email)))] : null,
                'ph' => $order->customer?->phone ? [hash('sha256', preg_replace('/\D/', '', $order->customer->phone))] : null,
            ]),
        ], $eventId);
    }

    /**
     * Forward storefront funnel events to CAPI using the shared browser event_id.
     *
     * @param  list<array<string, mixed>>  $events
     * @param  array{client_ip_address?: string|null, client_user_agent?: string|null, customer_id?: int|null}  $context
     */
    public function emitFromStorefrontEvents(array $events, array $context = []): void
    {
        foreach ($events as $event) {
            if (! is_array($event)) {
                continue;
            }

            $this->emitFromStorefrontEvent($event, $context);
        }
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array{client_ip_address?: string|null, client_user_agent?: string|null, customer_id?: int|null}  $context
     */
    public function emitFromStorefrontEvent(array $event, array $context = []): void
    {
        $type = (string) ($event['event'] ?? '');
        $eventName = match ($type) {
            AnalyticsEventType::ProductView->value => 'ViewContent',
            AnalyticsEventType::AddToCart->value => 'AddToCart',
            AnalyticsEventType::BeginCheckout->value => 'InitiateCheckout',
            default => null,
        };

        if ($eventName === null) {
            return;
        }

        $meta = isset($event['meta']) && is_array($event['meta']) ? $event['meta'] : [];
        $eventId = isset($meta['event_id']) && is_string($meta['event_id']) && $meta['event_id'] !== ''
            ? $meta['event_id']
            : null;

        $variant = isset($event['variant_id'])
            ? ProductVariant::query()->with('product')->find((int) $event['variant_id'])
            : null;
        $productId = isset($event['product_id']) ? (int) $event['product_id'] : $variant?->product_id;
        $product = $variant?->product ?? ($productId ? Product::query()->find($productId) : null);
        $quantity = max(1, (int) ($meta['quantity'] ?? 1));
        $currency = (string) ($event['currency'] ?? $meta['currency'] ?? config('sales_channels.currency', 'EGP'));
        $unitPrice = $variant ? (float) $variant->selling_price : 0.0;
        $value = isset($event['value']) ? (float) $event['value'] : (isset($meta['value']) ? (float) $meta['value'] : $unitPrice * $quantity);
        $contentId = $variant?->sku ?: ($product ? 'product-' . $product->id : null);
        $path = (string) ($event['path'] ?? '/');
        $storefront = rtrim((string) config('sales_channels.storefront_url'), '/');
        $customer = isset($context['customer_id'])
            ? Customer::query()->find((int) $context['customer_id'])
            : null;

        $customData = array_filter([
            'currency' => $currency,
            'value' => $value > 0 ? $value : null,
            'content_type' => 'product',
            'content_ids' => $contentId ? [$contentId] : null,
            'contents' => $contentId ? [[
                'id' => $contentId,
                'quantity' => $quantity,
                'item_price' => $unitPrice > 0 ? $unitPrice : null,
            ]] : null,
            'num_items' => $eventName === 'InitiateCheckout' ? null : $quantity,
        ], fn ($value) => $value !== null);

        $this->dispatch([
            'event_name' => $eventName,
            'event_source_url' => $storefront . (str_starts_with($path, '/') ? $path : '/' . $path),
            'action_source' => 'website',
            'custom_data' => $customData,
            'user_data' => array_filter([
                'client_ip_address' => $context['client_ip_address'] ?? null,
                'client_user_agent' => $context['client_user_agent'] ?? null,
                'fbp' => isset($meta['fbp']) ? (string) $meta['fbp'] : null,
                'fbc' => isset($meta['fbc']) ? (string) $meta['fbc'] : null,
                'em' => $customer?->email ? [hash('sha256', strtolower(trim($customer->email)))] : null,
                'ph' => $customer?->phone ? [hash('sha256', preg_replace('/\D/', '', (string) $customer->phone))] : null,
            ]),
        ], $eventId);
    }

    private function isEventEnabled(?SalesChannelTrackingConfig $config, string $eventName): bool
    {
        if (! $config) {
            return false;
        }

        $toggles = $config->event_toggles ?? [];

        if ($toggles === []) {
            return true;
        }

        // Map CAPI event names to toggle keys
        $toggleKey = match ($eventName) {
            'Purchase' => 'order_confirmed',
            'ViewContent' => 'product_viewed',
            'AddToCart' => 'product_added_to_cart',
            'InitiateCheckout' => 'checkout_started',
            default => $eventName,
        };

        return (bool) ($toggles[$toggleKey] ?? true);
    }
}
