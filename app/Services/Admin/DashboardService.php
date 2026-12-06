<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\OrderFeedbackStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DashboardService
{
    /**
     * Operational dashboard for a delivery-date range + daily trends.
     *
     * @return array<string, mixed>
     */
    public function daily(string $startDate, string $endDate, ?User $actor = null): array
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

        $startKey = $start->toDateString();
        $endKey = $end->toDateString();

        $deliveryBase = $this->scopedOrders($actor)
            ->whereNotNull('delivery_date')
            ->whereDate('delivery_date', '>=', $startKey)
            ->whereDate('delivery_date', '<=', $endKey);

        $placedBase = $this->scopedOrders($actor)
            ->where(function (Builder $query) use ($start, $end): void {
                $query
                    ->whereBetween('shopify_ordered_at', [$start, $end])
                    ->orWhere(function (Builder $inner) use ($start, $end): void {
                        $inner
                            ->whereNull('shopify_ordered_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            });

        $ordersCount = (clone $deliveryBase)->count();
        $revenue = (float) ((clone $deliveryBase)->sum('total_price') ?? 0);

        $pendingQuery = clone $deliveryBase;
        $this->constrainPendingAssignment($pendingQuery);
        $pendingAssignment = $pendingQuery->count();

        $byStatusRaw = (clone $deliveryBase)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count) => (int) $count)
            ->all();

        $byStatus = [];
        foreach (OrderStatus::values() as $status) {
            $byStatus[$status] = (int) ($byStatusRaw[$status] ?? 0);
        }

        $inHouse = (clone $deliveryBase)
            ->where('shipment_method', OrderShipmentMethod::InHouse->value)
            ->count();
        $bosta = (clone $deliveryBase)
            ->where('shipment_method', OrderShipmentMethod::Bosta->value)
            ->count();
        $shipmentUnset = (clone $deliveryBase)->whereNull('shipment_method')->count();

        $byPaymentRaw = (clone $deliveryBase)
            ->whereNotNull('payment_method')
            ->selectRaw('payment_method, COUNT(*) as aggregate')
            ->groupBy('payment_method')
            ->pluck('aggregate', 'payment_method')
            ->map(fn ($count) => (int) $count)
            ->all();

        $byPayment = [];
        foreach (OrderPaymentMethod::cases() as $method) {
            $byPayment[$method->value] = (int) ($byPaymentRaw[$method->value] ?? 0);
        }
        $byPayment['unset'] = (clone $deliveryBase)->whereNull('payment_method')->count();

        $byFeedbackRaw = (clone $deliveryBase)
            ->whereNotNull('feedback_status')
            ->selectRaw('feedback_status, COUNT(*) as aggregate')
            ->groupBy('feedback_status')
            ->pluck('aggregate', 'feedback_status')
            ->map(fn ($count) => (int) $count)
            ->all();

        $byFeedback = [];
        foreach (OrderFeedbackStatus::cases() as $feedback) {
            $byFeedback[$feedback->value] = (int) ($byFeedbackRaw[$feedback->value] ?? 0);
        }
        $byFeedback['unset'] = (clone $deliveryBase)->whereNull('feedback_status')->count();

        return [
            'start_date' => $startKey,
            'end_date' => $endKey,
            'date' => $endKey,
            'kpis' => [
                'delivery_orders' => $ordersCount,
                'delivery_revenue' => number_format($revenue, 2, '.', ''),
                'pending_assignment' => $pendingAssignment,
                'assigned' => max(0, $ordersCount - $pendingAssignment),
                'placed_orders' => (clone $placedBase)->count(),
                'placed_revenue' => number_format(
                    (float) ((clone $placedBase)->sum('total_price') ?? 0),
                    2,
                    '.',
                    '',
                ),
                'confirmed' => $byStatus[OrderStatus::Confirmed->value] ?? 0,
                'packaged' => $byStatus[OrderStatus::Packaged->value] ?? 0,
                'fulfilled' => $byStatus[OrderStatus::Fulfilled->value] ?? 0,
                'paid' => $byStatus[OrderStatus::Paid->value] ?? 0,
            ],
            'by_status' => $byStatus,
            'by_shipment' => [
                'in_house' => $inHouse,
                'bosta' => $bosta,
                'unset' => $shipmentUnset,
            ],
            'by_payment' => $byPayment,
            'by_feedback' => $byFeedback,
            'delivery_trend' => $this->deliveryTrend($actor, $start, $end),
            'placed_trend' => $this->placedTrend($actor, $start, $end),
        ];
    }

    /**
     * @return list<array{date: string, orders: int, revenue: string, paid: int}>
     */
    private function deliveryTrend(?User $actor, Carbon $start, Carbon $end): array
    {
        $startDay = $start->copy()->startOfDay();
        $endDay = $end->copy()->startOfDay();
        $days = $startDay->diffInDays($endDay) + 1;

        $rows = $this->scopedOrders($actor)
            ->whereNotNull('delivery_date')
            ->whereDate('delivery_date', '>=', $startDay->toDateString())
            ->whereDate('delivery_date', '<=', $endDay->toDateString())
            ->selectRaw('DATE(delivery_date) as day, COUNT(*) as orders, COALESCE(SUM(total_price), 0) as revenue, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as paid', [
                OrderStatus::Paid->value,
            ])
            ->groupBy(DB::raw('DATE(delivery_date)'))
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $trend = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $startDay->copy()->addDays($i)->toDateString();
            $row = $rows->get($day);
            $trend[] = [
                'date' => $day,
                'orders' => (int) ($row->orders ?? 0),
                'revenue' => number_format((float) ($row->revenue ?? 0), 2, '.', ''),
                'paid' => (int) ($row->paid ?? 0),
            ];
        }

        return $trend;
    }

    /**
     * @return list<array{date: string, orders: int, revenue: string}>
     */
    private function placedTrend(?User $actor, Carbon $start, Carbon $end): array
    {
        $startDay = $start->copy()->startOfDay();
        $endDay = $end->copy()->startOfDay();
        $days = $startDay->diffInDays($endDay) + 1;

        $rows = $this->scopedOrders($actor)
            ->where(function (Builder $query) use ($start, $end): void {
                $query
                    ->whereBetween('shopify_ordered_at', [$start, $end])
                    ->orWhere(function (Builder $inner) use ($start, $end): void {
                        $inner
                            ->whereNull('shopify_ordered_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            })
            ->selectRaw(
                'DATE(COALESCE(shopify_ordered_at, created_at)) as day, COUNT(*) as orders, COALESCE(SUM(total_price), 0) as revenue'
            )
            ->groupBy(DB::raw('DATE(COALESCE(shopify_ordered_at, created_at))'))
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $trend = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $startDay->copy()->addDays($i)->toDateString();
            $row = $rows->get($day);
            $trend[] = [
                'date' => $day,
                'orders' => (int) ($row->orders ?? 0),
                'revenue' => number_format((float) ($row->revenue ?? 0), 2, '.', ''),
            ];
        }

        return $trend;
    }

    /**
     * @return Builder<Order>
     */
    private function scopedOrders(?User $actor): Builder
    {
        $query = Order::query();

        if ($actor?->role === UserRole::Driver) {
            $query->where('driver_user_id', $actor->id);
        }

        return $query;
    }

    /**
     * @param  Builder<Order>  $query
     */
    private function constrainPendingAssignment(Builder $query): void
    {
        $query->where(function (Builder $builder): void {
            $builder
                ->whereNull('shipment_method')
                ->orWhere(function (Builder $inner): void {
                    $inner
                        ->where('shipment_method', OrderShipmentMethod::InHouse->value)
                        ->whereNull('driver_user_id');
                });
        });
    }
}
