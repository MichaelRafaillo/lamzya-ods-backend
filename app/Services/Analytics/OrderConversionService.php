<?php

declare(strict_types=1);

namespace App\Services\Analytics;

use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsEvent;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class OrderConversionService
{
    private const LOOKBACK_DAYS = 30;

    /**
     * @return array{
     *     fraud_risk: string,
     *     sessions_label: string|null,
     *     session_count: int,
     *     session_span_days: int|null,
     *     first_session: string|null,
     *     source: string|null,
     *     landing_page: string|null,
     *     visited_at: string|null
     * }
     */
    public function summarize(Order $order): array
    {
        $empty = [
            'fraud_risk' => 'Not available',
            'sessions_label' => null,
            'session_count' => 0,
            'session_span_days' => null,
            'first_session' => null,
            'source' => null,
            'landing_page' => null,
            'visited_at' => null,
        ];

        $anchor = AnalyticsEvent::query()
            ->where('order_id', $order->id)
            ->orderBy('occurred_at')
            ->first();

        if (! $anchor) {
            return $empty;
        }

        $orderAt = $order->created_at ?? now();
        $lookbackStart = $orderAt->copy()->subDays(self::LOOKBACK_DAYS);

        /** @var Collection<int, AnalyticsEvent> $events */
        $events = AnalyticsEvent::query()
            ->where('visitor_id', $anchor->visitor_id)
            ->where('occurred_at', '>=', $lookbackStart)
            ->where('occurred_at', '<=', $orderAt)
            ->orderBy('occurred_at')
            ->get();

        if ($events->isEmpty()) {
            return $empty;
        }

        $sessionIds = $events->pluck('session_id')->filter()->unique()->values();
        $sessionCount = $sessionIds->count();

        /** @var Carbon $firstAt */
        $firstAt = $events->first()->occurred_at;
        /** @var Carbon $lastAt */
        $lastAt = $events->last()->occurred_at;
        $spanDays = max(1, (int) $firstAt->copy()->startOfDay()->diffInDays($lastAt->copy()->startOfDay()) + 1);

        $firstEvent = $events->first();
        $sourceLabel = $this->sourceLabelFromMeta(is_array($firstEvent->meta) ? $firstEvent->meta : []);

        $landing = $events
            ->first(fn (AnalyticsEvent $event): bool => $event->event === AnalyticsEventType::PageView && filled($event->path));

        if (! $landing) {
            $landing = $events->first(fn (AnalyticsEvent $event): bool => filled($event->path));
        }

        return [
            'fraud_risk' => 'Not available',
            'sessions_label' => $this->sessionsLabel($sessionCount, $spanDays),
            'session_count' => $sessionCount,
            'session_span_days' => $spanDays,
            'first_session' => $sourceLabel,
            'source' => $sourceLabel,
            'landing_page' => $landing?->path,
            'visited_at' => $firstAt->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function sourceLabelFromMeta(array $meta): string
    {
        $utmSource = trim((string) ($meta['utm_source'] ?? ''));
        if ($utmSource !== '') {
            $medium = trim((string) ($meta['utm_medium'] ?? ''));

            return $medium !== '' ? $utmSource.' / '.$medium : $utmSource;
        }

        $referrer = trim((string) ($meta['referrer'] ?? ''));
        if ($referrer !== '') {
            return $referrer;
        }

        return 'Direct';
    }

    private function sessionsLabel(int $sessionCount, int $spanDays): string
    {
        $sessionWord = $sessionCount === 1 ? 'session' : 'sessions';
        $dayWord = $spanDays === 1 ? 'day' : 'days';

        return "{$sessionCount} {$sessionWord} over {$spanDays} {$dayWord}";
    }
}
