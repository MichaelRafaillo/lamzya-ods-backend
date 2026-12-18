<?php

declare(strict_types=1);

namespace App\Services\Analytics;

use App\Enums\AnalyticsDeviceType;
use App\Models\AnalyticsEvent;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AnalyticsService
{
    public function __construct(
        private readonly SalesAnalyticsService $sales,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(string $startDate, string $endDate): array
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

        $days = $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
        $previousEnd = $start->copy()->subDay()->endOfDay();
        $previousStart = $previousEnd->copy()->subDays($days - 1)->startOfDay();

        $currentSales = $this->sales->summarize($start, $end);
        $previousSales = $this->sales->summarize($previousStart, $previousEnd);

        $sessions = $this->sessionCount($start, $end);
        $previousSessions = $this->sessionCount($previousStart, $previousEnd);

        $conversionRate = $sessions > 0
            ? round(($currentSales['orders_count'] / $sessions) * 100, 2)
            : 0.0;
        $previousConversion = $previousSessions > 0
            ? round(($previousSales['orders_count'] / $previousSessions) * 100, 2)
            : 0.0;

        $salesTrend = $this->sales->salesOverTime($start, $end);
        $sessionsTrend = $this->sessionsOverTime($start, $end);

        return [
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'compare_start_date' => $previousStart->toDateString(),
            'compare_end_date' => $previousEnd->toDateString(),
            'kpis' => [
                'sessions' => [
                    'value' => $sessions,
                    'previous' => $previousSessions,
                    'change_percent' => $this->changePercent($sessions, $previousSessions),
                    'sparkline' => array_column($sessionsTrend, 'sessions'),
                ],
                'conversion_rate' => [
                    'value' => $conversionRate,
                    'previous' => $previousConversion,
                    'change_percent' => $this->changePercent($conversionRate, $previousConversion),
                    'sparkline' => $this->dailyConversionSparkline($salesTrend, $sessionsTrend),
                ],
                'total_sales' => [
                    'value' => $this->money($currentSales['total_sales']),
                    'previous' => $this->money($previousSales['total_sales']),
                    'change_percent' => $this->changePercent($currentSales['total_sales'], $previousSales['total_sales']),
                    'sparkline' => array_column($salesTrend, 'total'),
                ],
                'average_order_value' => [
                    'value' => $this->money($currentSales['average_order_value']),
                    'previous' => $this->money($previousSales['average_order_value']),
                    'change_percent' => $this->changePercent(
                        $currentSales['average_order_value'],
                        $previousSales['average_order_value'],
                    ),
                    'sparkline' => array_map(
                        static fn (array $row): float => $row['orders'] > 0
                            ? round($row['total'] / $row['orders'], 2)
                            : 0.0,
                        $salesTrend,
                    ),
                ],
                'orders_count' => [
                    'value' => $currentSales['orders_count'],
                    'previous' => $previousSales['orders_count'],
                    'change_percent' => $this->changePercent(
                        $currentSales['orders_count'],
                        $previousSales['orders_count'],
                    ),
                    'sparkline' => array_column($salesTrend, 'orders'),
                ],
                'gross_sales' => [
                    'value' => $this->money($currentSales['gross_sales']),
                    'previous' => $this->money($previousSales['gross_sales']),
                    'change_percent' => $this->changePercent($currentSales['gross_sales'], $previousSales['gross_sales']),
                    'sparkline' => array_column($salesTrend, 'total'),
                ],
            ],
            'total_sales_over_time' => array_map(
                fn (array $row): array => [
                    'date' => $row['date'],
                    'total' => $this->money($row['total']),
                    'orders' => $row['orders'],
                ],
                $salesTrend,
            ),
            'sessions_over_time' => array_map(
                fn (array $row): array => [
                    'date' => $row['date'],
                    'sessions' => $row['sessions'],
                ],
                $sessionsTrend,
            ),
            'total_sales_breakdown' => [
                ['key' => 'gross_sales', 'label' => 'Gross sales', 'value' => $this->money($currentSales['gross_sales'])],
                ['key' => 'discounts', 'label' => 'Discounts', 'value' => $this->money(-1 * $currentSales['total_discounts'])],
                ['key' => 'shipping', 'label' => 'Shipping charges', 'value' => $this->money($currentSales['total_shipping'])],
                ['key' => 'taxes', 'label' => 'Taxes', 'value' => $this->money($currentSales['total_tax'])],
                ['key' => 'total_sales', 'label' => 'Total sales', 'value' => $this->money($currentSales['total_sales']), 'emphasis' => true],
            ],
            'sales_by_product' => array_map(
                fn (array $row): array => [
                    'product_id' => $row['product_id'],
                    'title' => $row['title'],
                    'quantity' => $row['quantity'],
                    'revenue' => $this->money($row['revenue']),
                ],
                $this->sales->salesByProduct($start, $end),
            ),
            'sessions_by_device' => $this->sessionsByDevice($start, $end),
        ];
    }

    /**
     * Distinct sessions in range, attributed to the first event's device type.
     *
     * @return list<array{key: string, label: string, sessions: int, share_percent: float}>
     */
    public function sessionsByDevice(Carbon $start, Carbon $end): array
    {
        // Resolve one device per session (first event), then aggregate.
        // Outer GROUP BY on a subquery column satisfies MySQL ONLY_FULL_GROUP_BY.
        $firstIds = AnalyticsEvent::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('MIN(id) as first_id')
            ->groupBy('session_id');

        $sessionDevices = DB::table('analytics_events as ae')
            ->joinSub($firstIds, 'first_events', function ($join): void {
                $join->on('ae.id', '=', 'first_events.first_id');
            })
            ->selectRaw("COALESCE(NULLIF(ae.device_type, ''), 'unknown') as device_type");

        $rows = DB::query()
            ->fromSub($sessionDevices, 'session_devices')
            ->select('device_type')
            ->selectRaw('COUNT(*) as sessions')
            ->groupBy('device_type')
            ->orderByDesc('sessions')
            ->get();

        $total = (int) $rows->sum('sessions');
        $byKey = $rows->keyBy('device_type');

        $ordered = [];
        foreach ([AnalyticsDeviceType::Mobile, AnalyticsDeviceType::Tablet, AnalyticsDeviceType::Desktop] as $device) {
            $sessions = (int) ($byKey->get($device->value)->sessions ?? 0);
            $ordered[] = [
                'key' => $device->value,
                'label' => $device->label(),
                'sessions' => $sessions,
                'share_percent' => $total > 0 ? round(($sessions / $total) * 100, 1) : 0.0,
            ];
            $byKey->forget($device->value);
        }

        foreach ($byKey as $key => $row) {
            $device = AnalyticsDeviceType::normalize($key);
            $sessions = (int) $row->sessions;
            $ordered[] = [
                'key' => $device->value,
                'label' => $device->label(),
                'sessions' => $sessions,
                'share_percent' => $total > 0 ? round(($sessions / $total) * 100, 1) : 0.0,
            ];
        }

        return $ordered;
    }

    private function sessionCount(Carbon $start, Carbon $end): int
    {
        return (int) AnalyticsEvent::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('COUNT(DISTINCT session_id) as aggregate')
            ->value('aggregate');
    }

    /**
     * @return list<array{date: string, sessions: int}>
     */
    private function sessionsOverTime(Carbon $start, Carbon $end): array
    {
        $startDay = $start->copy()->startOfDay();
        $endDay = $end->copy()->startOfDay();
        $days = $startDay->diffInDays($endDay) + 1;

        $dateExpr = DB::connection()->getDriverName() === 'sqlite'
            ? 'DATE(occurred_at)'
            : 'DATE(occurred_at)';

        $rows = AnalyticsEvent::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw($dateExpr.' as day')
            ->selectRaw('COUNT(DISTINCT session_id) as sessions')
            ->groupBy(DB::raw('day'))
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $trend = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $startDay->copy()->addDays($i)->toDateString();
            $row = $rows->get($day);
            $trend[] = [
                'date' => $day,
                'sessions' => (int) ($row->sessions ?? 0),
            ];
        }

        return $trend;
    }

    /**
     * @param  list<array{date: string, total: float, orders: int}>  $salesTrend
     * @param  list<array{date: string, sessions: int}>  $sessionsTrend
     * @return list<float>
     */
    private function dailyConversionSparkline(array $salesTrend, array $sessionsTrend): array
    {
        $byDate = [];
        foreach ($sessionsTrend as $row) {
            $byDate[$row['date']] = $row['sessions'];
        }

        return array_map(static function (array $row) use ($byDate): float {
            $sessions = (int) ($byDate[$row['date']] ?? 0);

            return $sessions > 0 ? round(($row['orders'] / $sessions) * 100, 2) : 0.0;
        }, $salesTrend);
    }

    private function changePercent(float|int $current, float|int $previous): ?float
    {
        if ((float) $previous === 0.0) {
            return (float) $current === 0.0 ? 0.0 : null;
        }

        return round((((float) $current - (float) $previous) / (float) $previous) * 100, 2);
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
