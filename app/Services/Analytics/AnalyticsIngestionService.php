<?php

declare(strict_types=1);

namespace App\Services\Analytics;

use App\Enums\AnalyticsDeviceType;
use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsEvent;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Str;

class AnalyticsIngestionService
{
    /**
     * @param  list<array<string, mixed>>  $events
     * @return int Number of rows persisted
     */
    public function ingestBatch(array $events, ?string $cartToken = null, ?int $customerId = null): int
    {
        $rows = [];
        $now = now();

        foreach ($events as $event) {
            if (! is_array($event)) {
                continue;
            }

            $type = (string) ($event['event'] ?? '');
            if (! in_array($type, AnalyticsEventType::values(), true)) {
                continue;
            }

            $visitorId = $this->normalizeUuid((string) ($event['visitor_id'] ?? ''));
            $sessionId = $this->normalizeUuid((string) ($event['session_id'] ?? ''));
            if ($visitorId === null || $sessionId === null) {
                continue;
            }

            $occurredAt = $this->parseOccurredAt($event['occurred_at'] ?? null) ?? $now;
            $meta = isset($event['meta']) && is_array($event['meta']) ? $event['meta'] : [];
            $deviceType = $this->resolveDeviceType($event['device_type'] ?? null, $meta);

            $rows[] = [
                'occurred_at' => $occurredAt,
                'visitor_id' => $visitorId,
                'session_id' => $sessionId,
                'device_type' => $deviceType,
                'event' => $type,
                'path' => $this->nullableString($event['path'] ?? null, 500),
                'product_id' => $this->nullablePositiveInt($event['product_id'] ?? null),
                'variant_id' => $this->nullablePositiveInt($event['variant_id'] ?? null),
                'cart_token' => $this->nullableString($event['cart_token'] ?? $cartToken, 100),
                'customer_id' => $this->nullablePositiveInt($event['customer_id'] ?? $customerId),
                'order_id' => $this->nullablePositiveInt($event['order_id'] ?? null),
                'meta' => $meta !== [] ? json_encode($meta) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows === []) {
            return 0;
        }

        AnalyticsEvent::query()->insert($rows);

        return count($rows);
    }

    /**
     * Server-truth purchase event after checkout succeeds.
     */
    public function recordPurchase(Order $order, ?string $visitorId = null, ?string $sessionId = null, ?string $cartToken = null): void
    {
        $visitor = $this->normalizeUuid((string) ($visitorId ?: Str::uuid())) ?? (string) Str::uuid();
        $session = $this->normalizeUuid((string) ($sessionId ?: Str::uuid())) ?? (string) Str::uuid();

        AnalyticsEvent::query()->create([
            'occurred_at' => $order->created_at ?? now(),
            'visitor_id' => $visitor,
            'session_id' => $session,
            'device_type' => AnalyticsDeviceType::Unknown->value,
            'event' => AnalyticsEventType::Purchase,
            'path' => '/checkout',
            'cart_token' => $cartToken,
            'customer_id' => $order->customer_id,
            'order_id' => $order->id,
            'meta' => [
                'order_number' => $order->number,
                'total_price' => (string) $order->total_price,
                'source' => 'server',
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function resolveDeviceType(mixed $explicit, array $meta): string
    {
        $candidate = $explicit ?? ($meta['device_type'] ?? null);

        return AnalyticsDeviceType::normalize($candidate)->value;
    }

    private function normalizeUuid(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        return Str::isUuid($value) ? strtolower($value) : null;
    }

    private function parseOccurredAt(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $carbon = Carbon::parse((string) $value);
            if ($carbon->isFuture()) {
                return now();
            }

            return $carbon;
        } catch (\Throwable) {
            return null;
        }
    }

    private function nullableString(mixed $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : mb_substr($string, 0, $max);
    }

    private function nullablePositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
