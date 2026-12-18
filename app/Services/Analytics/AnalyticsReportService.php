<?php

declare(strict_types=1);

namespace App\Services\Analytics;

use App\Models\AnalyticsEvent;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AnalyticsReportService
{
    public function __construct(
        private readonly SalesAnalyticsService $sales,
        private readonly AnalyticsService $analytics,
    ) {}

    /**
     * @return list<array{key: string, title: string, description: string, category: string}>
     */
    public function catalog(): array
    {
        return [
            [
                'key' => 'sessions-over-time',
                'title' => 'Sessions over time',
                'description' => 'Storefront sessions and visitors by day.',
                'category' => 'Acquisition',
            ],
            [
                'key' => 'sessions-by-device-type',
                'title' => 'Sessions by device type',
                'description' => 'Sessions in your online store, broken down by the user\'s device type.',
                'category' => 'Acquisition',
            ],
            [
                'key' => 'total-sales-over-time',
                'title' => 'Total sales over time',
                'description' => 'Placed order sales and order count by day.',
                'category' => 'Sales',
            ],
            [
                'key' => 'orders-over-time',
                'title' => 'Orders over time',
                'description' => 'Number of placed orders by day.',
                'category' => 'Sales',
            ],
            [
                'key' => 'conversion-over-time',
                'title' => 'Conversion rate over time',
                'description' => 'Orders divided by sessions, by day.',
                'category' => 'Acquisition',
            ],
            [
                'key' => 'average-order-value-over-time',
                'title' => 'Average order value over time',
                'description' => 'Average order value by day.',
                'category' => 'Sales',
            ],
        ];
    }

    /**
     * @param  list<string>|null  $metrics
     * @return array<string, mixed>
     */
    public function run(string $key, string $startDate, string $endDate, ?array $metrics = null, string $dimension = 'day'): array
    {
        [$start, $end] = $this->parseRange($startDate, $endDate);

        if ($key === 'sessions-by-device-type') {
            if (! in_array($dimension, ['day', 'device_type'], true)) {
                throw ValidationException::withMessages([
                    'dimension' => ['Only device_type is supported for this report.'],
                ]);
            }

            return $this->sessionsByDeviceType($start, $end, $metrics);
        }

        if ($dimension !== 'day') {
            throw ValidationException::withMessages([
                'dimension' => ['Only the day dimension is supported.'],
            ]);
        }

        return match ($key) {
            'sessions-over-time' => $this->sessionsOverTime($start, $end, $metrics),
            'total-sales-over-time' => $this->salesOverTime($start, $end, $metrics, 'total_sales'),
            'orders-over-time' => $this->salesOverTime($start, $end, $metrics, 'orders'),
            'average-order-value-over-time' => $this->salesOverTime($start, $end, $metrics, 'average_order_value'),
            'conversion-over-time' => $this->conversionOverTime($start, $end, $metrics),
            default => throw new InvalidArgumentException('Unknown analytics report.'),
        };
    }

    /**
     * @param  list<string>|null  $metrics
     * @return array<string, mixed>
     */
    private function sessionsByDeviceType(Carbon $start, Carbon $end, ?array $metrics): array
    {
        $available = [
            ['key' => 'sessions', 'label' => 'Sessions', 'format' => 'number'],
            ['key' => 'share_percent', 'label' => 'Share', 'format' => 'percent'],
        ];
        $selected = $this->resolveMetrics($metrics, $available, ['sessions']);

        $breakdown = $this->analytics->sessionsByDevice($start, $end);
        $rows = array_map(static fn (array $row): array => [
            'device_type' => $row['key'],
            'label' => $row['label'],
            'sessions' => $row['sessions'],
            'share_percent' => $row['share_percent'],
        ], $breakdown);

        $totals = [
            'sessions' => (int) array_sum(array_column($rows, 'sessions')),
            'share_percent' => 100.0,
        ];

        $labels = [];
        foreach ($available as $metric) {
            $labels[$metric['key']] = $metric['label'];
        }

        return [
            'key' => 'sessions-by-device-type',
            'title' => 'Sessions by device type',
            'description' => 'Sessions in your online store, broken down by the user\'s device type.',
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'dimension' => 'device_type',
            'visualization' => 'donut',
            'available_metrics' => $available,
            'metrics' => $selected,
            'headline_metric' => 'sessions',
            'totals' => $totals,
            'rows' => $rows,
            'query' => [
                'from' => 'sessions',
                'show' => array_map(static fn (string $metric): string => $metric, $selected),
                'show_labels' => array_map(static fn (string $metric): string => $labels[$metric] ?? $metric, $selected),
                'where' => [],
                'group_by' => 'device_type',
            ],
            'refreshed_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  list<string>|null  $metrics
     * @return array<string, mixed>
     */
    private function sessionsOverTime(Carbon $start, Carbon $end, ?array $metrics): array
    {
        $available = [
            ['key' => 'sessions', 'label' => 'Sessions', 'format' => 'number'],
            ['key' => 'visitors', 'label' => 'Online store visitors', 'format' => 'number'],
        ];
        $selected = $this->resolveMetrics($metrics, $available, ['sessions']);

        $rows = $this->sessionVisitorSeries($start, $end);
        $totals = [
            'sessions' => (int) AnalyticsEvent::query()
                ->whereBetween('occurred_at', [$start, $end])
                ->selectRaw('COUNT(DISTINCT session_id) as aggregate')
                ->value('aggregate'),
            'visitors' => (int) AnalyticsEvent::query()
                ->whereBetween('occurred_at', [$start, $end])
                ->selectRaw('COUNT(DISTINCT visitor_id) as aggregate')
                ->value('aggregate'),
        ];

        return $this->payload(
            key: 'sessions-over-time',
            title: 'Sessions over time',
            from: 'sessions',
            start: $start,
            end: $end,
            available: $available,
            selected: $selected,
            rows: $rows,
            totals: $totals,
            headlineMetric: 'sessions',
        );
    }

    /**
     * @param  list<string>|null  $metrics
     * @return array<string, mixed>
     */
    private function salesOverTime(Carbon $start, Carbon $end, ?array $metrics, string $headline): array
    {
        $available = [
            ['key' => 'total_sales', 'label' => 'Total sales', 'format' => 'money'],
            ['key' => 'orders', 'label' => 'Orders', 'format' => 'number'],
            ['key' => 'average_order_value', 'label' => 'Average order value', 'format' => 'money'],
        ];

        $default = match ($headline) {
            'orders' => ['orders'],
            'average_order_value' => ['average_order_value'],
            default => ['total_sales'],
        };

        $selected = $this->resolveMetrics($metrics, $available, $default);
        $trend = $this->sales->salesOverTime($start, $end);
        $summary = $this->sales->summarize($start, $end);

        $rows = array_map(static function (array $row): array {
            $orders = (int) $row['orders'];
            $total = (float) $row['total'];

            return [
                'date' => $row['date'],
                'total_sales' => round($total, 2),
                'orders' => $orders,
                'average_order_value' => $orders > 0 ? round($total / $orders, 2) : 0.0,
            ];
        }, $trend);

        $totals = [
            'total_sales' => round($summary['total_sales'], 2),
            'orders' => $summary['orders_count'],
            'average_order_value' => round($summary['average_order_value'], 2),
        ];

        $title = match ($headline) {
            'orders' => 'Orders over time',
            'average_order_value' => 'Average order value over time',
            default => 'Total sales over time',
        };

        $key = match ($headline) {
            'orders' => 'orders-over-time',
            'average_order_value' => 'average-order-value-over-time',
            default => 'total-sales-over-time',
        };

        return $this->payload(
            key: $key,
            title: $title,
            from: 'orders',
            start: $start,
            end: $end,
            available: $available,
            selected: $selected,
            rows: $rows,
            totals: $totals,
            headlineMetric: $headline === 'orders' ? 'orders' : ($headline === 'average_order_value' ? 'average_order_value' : 'total_sales'),
        );
    }

    /**
     * @param  list<string>|null  $metrics
     * @return array<string, mixed>
     */
    private function conversionOverTime(Carbon $start, Carbon $end, ?array $metrics): array
    {
        $available = [
            ['key' => 'conversion_rate', 'label' => 'Conversion rate', 'format' => 'percent'],
            ['key' => 'orders', 'label' => 'Orders', 'format' => 'number'],
            ['key' => 'sessions', 'label' => 'Sessions', 'format' => 'number'],
        ];
        $selected = $this->resolveMetrics($metrics, $available, ['conversion_rate']);

        $sessions = $this->sessionVisitorSeries($start, $end);
        $sales = $this->sales->salesOverTime($start, $end);
        $salesByDate = [];
        foreach ($sales as $row) {
            $salesByDate[$row['date']] = $row;
        }

        $rows = [];
        $totalOrders = 0;
        $totalSessions = 0;
        foreach ($sessions as $row) {
            $orders = (int) ($salesByDate[$row['date']]['orders'] ?? 0);
            $sessionCount = (int) $row['sessions'];
            $totalOrders += $orders;
            $totalSessions += $sessionCount;
            $rows[] = [
                'date' => $row['date'],
                'sessions' => $sessionCount,
                'orders' => $orders,
                'conversion_rate' => $sessionCount > 0
                    ? round(($orders / $sessionCount) * 100, 2)
                    : 0.0,
            ];
        }

        $totals = [
            'sessions' => $totalSessions,
            'orders' => $totalOrders,
            'conversion_rate' => $totalSessions > 0
                ? round(($totalOrders / $totalSessions) * 100, 2)
                : 0.0,
        ];

        return $this->payload(
            key: 'conversion-over-time',
            title: 'Conversion rate over time',
            from: 'sessions',
            start: $start,
            end: $end,
            available: $available,
            selected: $selected,
            rows: $rows,
            totals: $totals,
            headlineMetric: 'conversion_rate',
        );
    }

    /**
     * @return list<array{date: string, sessions: int, visitors: int}>
     */
    private function sessionVisitorSeries(Carbon $start, Carbon $end): array
    {
        $startDay = $start->copy()->startOfDay();
        $endDay = $end->copy()->startOfDay();
        $days = $startDay->diffInDays($endDay) + 1;
        $dateExpr = 'DATE(occurred_at)';

        $rows = AnalyticsEvent::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw($dateExpr.' as day')
            ->selectRaw('COUNT(DISTINCT session_id) as sessions')
            ->selectRaw('COUNT(DISTINCT visitor_id) as visitors')
            ->groupBy(DB::raw('day'))
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $startDay->copy()->addDays($i)->toDateString();
            $row = $rows->get($day);
            $series[] = [
                'date' => $day,
                'sessions' => (int) ($row->sessions ?? 0),
                'visitors' => (int) ($row->visitors ?? 0),
            ];
        }

        return $series;
    }

    /**
     * @param  list<array{key: string, label: string, format: string}>  $available
     * @param  list<string>|null  $metrics
     * @param  list<string>  $defaults
     * @return list<string>
     */
    private function resolveMetrics(?array $metrics, array $available, array $defaults): array
    {
        $allowed = array_column($available, 'key');

        if ($metrics === null || $metrics === []) {
            return $defaults;
        }

        $selected = array_values(array_intersect($allowed, $metrics));

        if ($selected === []) {
            throw ValidationException::withMessages([
                'metrics' => ['Select at least one valid metric.'],
            ]);
        }

        return $selected;
    }

    /**
     * @param  list<array{key: string, label: string, format: string}>  $available
     * @param  list<string>  $selected
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, float|int>  $totals
     * @return array<string, mixed>
     */
    private function payload(
        string $key,
        string $title,
        string $from,
        Carbon $start,
        Carbon $end,
        array $available,
        array $selected,
        array $rows,
        array $totals,
        string $headlineMetric,
    ): array {
        $labels = [];
        foreach ($available as $metric) {
            $labels[$metric['key']] = $metric['label'];
        }

        return [
            'key' => $key,
            'title' => $title,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'dimension' => 'day',
            'available_metrics' => $available,
            'metrics' => $selected,
            'headline_metric' => $headlineMetric,
            'totals' => $totals,
            'rows' => $rows,
            'query' => [
                'from' => $from,
                'show' => array_map(static fn (string $metric): string => $metric, $selected),
                'show_labels' => array_map(static fn (string $metric): string => $labels[$metric] ?? $metric, $selected),
                'where' => [],
            ],
            'refreshed_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function parseRange(string $startDate, string $endDate): array
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'end_date' => ['End date must be on or after start date.'],
            ]);
        }

        if ($start->diffInDays($end) > 90) {
            throw ValidationException::withMessages([
                'end_date' => ['Date range cannot exceed 90 days.'],
            ]);
        }

        return [$start, $end];
    }
}
