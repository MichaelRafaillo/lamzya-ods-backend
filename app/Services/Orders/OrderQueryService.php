<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\OrderShipmentMethod;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class OrderQueryService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(array $filters = [], ?User $actor = null): LengthAwarePaginator
    {
        $query = Order::query()
            ->with(['customer', 'driver', 'items'])
            ->withCount('items')
            ->latest();

        if ($actor?->role === UserRole::Driver) {
            $query->where('driver_user_id', $actor->id);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['shipment_method'])) {
            $query->where('shipment_method', $filters['shipment_method']);
        }

        if (! empty($filters['payment_method'])) {
            $query->where('payment_method', $filters['payment_method']);
        }

        if (array_key_exists('is_paid', $filters) && $filters['is_paid'] !== null && $filters['is_paid'] !== '') {
            $isPaid = filter_var($filters['is_paid'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isPaid !== null) {
                $query->where('is_paid', $isPaid);
            }
        }

        if (! empty($filters['feedback_status'])) {
            $query->where('feedback_status', $filters['feedback_status']);
        }

        if (! empty($filters['driver_user_id'])) {
            $query->where('driver_user_id', $filters['driver_user_id']);
        }

        if (! empty($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }

        if (! empty($filters['delivery_date'])) {
            $query->whereDate('delivery_date', $filters['delivery_date']);
        }

        if (($filters['assignment'] ?? '') === 'pending') {
            $this->constrainPendingAssignment($query);
        } elseif (($filters['assignment'] ?? '') === 'assigned') {
            $this->constrainAssignedFulfillment($query);
        }

        if (array_key_exists('linked_to_shopify', $filters) && $filters['linked_to_shopify'] !== null && $filters['linked_to_shopify'] !== '') {
            $linked = filter_var($filters['linked_to_shopify'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($linked === true) {
                $query->whereNotNull('shopify_gid');
            } elseif ($linked === false) {
                $query->whereNull('shopify_gid');
            }
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $like = '%'.$search.'%';

            $query->where(function (Builder $builder) use ($search, $like): void {
                $builder
                    ->where('name', 'like', $like)
                    ->orWhere('shopify_order_number', 'like', $like)
                    ->orWhere('shopify_gid', 'like', $like)
                    ->orWhere('bosta_tracking_number', 'like', $like)
                    ->orWhere('bosta_delivery_id', 'like', $like);

                if (ctype_digit($search)) {
                    $builder->orWhere('number', (int) $search)->orWhere('id', (int) $search);
                }

                $builder->orWhere('customer_snapshot->display_name', 'like', $like)
                    ->orWhere('customer_snapshot->email', 'like', $like)
                    ->orWhere('customer_snapshot->phone', 'like', $like);
            });
        }

        if (($filters['sort'] ?? '') === 'assignment') {
            $query->reorder()
                ->orderByRaw(
                    'CASE
                        WHEN shipment_method IS NULL THEN 0
                        WHEN shipment_method = ? AND driver_user_id IS NULL THEN 0
                        ELSE 1
                    END',
                    [OrderShipmentMethod::InHouse->value],
                )
                ->orderBy('id');
        }

        $perPage = (int) ($filters['per_page'] ?? 15);
        $page = (int) ($filters['page'] ?? 1);

        return $query->paginate(max(1, min($perPage, 100)), ['*'], 'page', max(1, $page));
    }

    /**
     * @return array{
     *     delivery_date: string,
     *     total: int,
     *     pending: int,
     *     assigned: int,
     *     in_house: int,
     *     bosta: int,
     *     by_status: array<string, int>
     * }
     */
    public function assignmentStats(string $deliveryDate, ?User $actor = null): array
    {
        $base = Order::query()->whereDate('delivery_date', $deliveryDate);

        if ($actor?->role === UserRole::Driver) {
            $base->where('driver_user_id', $actor->id);
        }

        $total = (clone $base)->count();
        $pending = (clone $base);
        $this->constrainPendingAssignment($pending);
        $pendingCount = $pending->count();

        $inHouse = (clone $base)->where('shipment_method', OrderShipmentMethod::InHouse->value)->count();
        $bosta = (clone $base)->where('shipment_method', OrderShipmentMethod::Bosta->value)->count();

        $byStatus = (clone $base)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count) => (int) $count)
            ->all();

        $statusCounts = [];
        foreach (OrderStatus::values() as $status) {
            $statusCounts[$status] = (int) ($byStatus[$status] ?? 0);
        }

        return [
            'delivery_date' => $deliveryDate,
            'total' => $total,
            'pending' => $pendingCount,
            'assigned' => max(0, $total - $pendingCount),
            'in_house' => $inHouse,
            'bosta' => $bosta,
            'by_status' => $statusCounts,
        ];
    }

    public function loadFull(Order $order): Order
    {
        return $order->load([
            'customer',
            'driver',
            'inventory',
            'items.variant.product',
            'visibleAppLogs.creator',
        ]);
    }

    /**
     * @param  Builder<Order>  $query
     */
    public function constrainPendingAssignment(Builder $query): void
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

    /**
     * @param  Builder<Order>  $query
     */
    public function constrainAssignedFulfillment(Builder $query): void
    {
        $query->where(function (Builder $builder): void {
            $builder
                ->where(function (Builder $inner): void {
                    $inner
                        ->where('shipment_method', OrderShipmentMethod::InHouse->value)
                        ->whereNotNull('driver_user_id');
                })
                ->orWhere('shipment_method', OrderShipmentMethod::Bosta->value);
        });
    }
}
