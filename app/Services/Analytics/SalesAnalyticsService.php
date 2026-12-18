<?php

declare(strict_types=1);

namespace App\Services\Analytics;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SalesAnalyticsService
{
    /**
     * @return array{
     *     orders_count: int,
     *     gross_sales: float,
     *     total_discounts: float,
     *     total_shipping: float,
     *     total_tax: float,
     *     total_sales: float,
     *     average_order_value: float
     * }
     */
    public function summarize(Carbon $start, Carbon $end): array
    {
        $row = $this->placedOrdersQuery($start, $end)
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('COALESCE(SUM(subtotal_price), 0) as gross_sales')
            ->selectRaw('COALESCE(SUM(total_discounts), 0) as total_discounts')
            ->selectRaw('COALESCE(SUM(total_shipping), 0) as total_shipping')
            ->selectRaw('COALESCE(SUM(total_tax), 0) as total_tax')
            ->selectRaw('COALESCE(SUM(total_price), 0) as total_sales')
            ->first();

        $ordersCount = (int) ($row->orders_count ?? 0);
        $totalSales = (float) ($row->total_sales ?? 0);

        return [
            'orders_count' => $ordersCount,
            'gross_sales' => (float) ($row->gross_sales ?? 0),
            'total_discounts' => (float) ($row->total_discounts ?? 0),
            'total_shipping' => (float) ($row->total_shipping ?? 0),
            'total_tax' => (float) ($row->total_tax ?? 0),
            'total_sales' => $totalSales,
            'average_order_value' => $ordersCount > 0 ? round($totalSales / $ordersCount, 2) : 0.0,
        ];
    }

    /**
     * @return list<array{date: string, total: float, orders: int}>
     */
    public function salesOverTime(Carbon $start, Carbon $end): array
    {
        $startDay = $start->copy()->startOfDay();
        $endDay = $end->copy()->startOfDay();
        $days = $startDay->diffInDays($endDay) + 1;

        $rows = $this->placedOrdersQuery($start, $end)
            ->selectRaw($this->placedDateExpression().' as day')
            ->selectRaw('COUNT(*) as orders')
            ->selectRaw('COALESCE(SUM(total_price), 0) as total')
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
                'total' => round((float) ($row->total ?? 0), 2),
                'orders' => (int) ($row->orders ?? 0),
            ];
        }

        return $trend;
    }

    /**
     * @return list<array{product_id: int|null, title: string, quantity: int, revenue: float}>
     */
    public function salesByProduct(Carbon $start, Carbon $end, int $limit = 8): array
    {
        $orderIds = $this->placedOrdersQuery($start, $end)->pluck('id');

        if ($orderIds->isEmpty()) {
            return [];
        }

        return OrderItem::query()
            ->whereIn('order_id', $orderIds)
            ->selectRaw('product_id, MAX(title) as title, SUM(quantity) as quantity, COALESCE(SUM(line_total), 0) as revenue')
            ->groupBy('product_id')
            ->orderByDesc('revenue')
            ->limit(max(1, min($limit, 20)))
            ->get()
            ->map(fn ($row): array => [
                'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                'title' => (string) ($row->title ?: 'Unknown product'),
                'quantity' => (int) $row->quantity,
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->all();
    }

    /**
     * @return Builder<Order>
     */
    public function placedOrdersQuery(Carbon $start, Carbon $end): Builder
    {
        return Order::query()
            ->whereNotIn('status', [
                OrderStatus::CancelledOnConfirmation->value,
                OrderStatus::CancelledInDelivery->value,
            ])
            ->where(function (Builder $query) use ($start, $end): void {
                $query
                    ->whereBetween('ordered_at', [$start, $end])
                    ->orWhere(function (Builder $inner) use ($start, $end): void {
                        $inner
                            ->whereNull('ordered_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            });
    }

    private function placedDateExpression(): string
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            return "DATE(COALESCE(ordered_at, created_at))";
        }

        return 'DATE(COALESCE(ordered_at, created_at))';
    }
}
