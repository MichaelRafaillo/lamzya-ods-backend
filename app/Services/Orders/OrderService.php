<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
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
        private readonly AppLogService $appLogs,
    ) {}
    /**
     * @param  array{
     *     search?: string,
     *     status?: string,
     *     shipment_method?: string,
     *     payment_method?: string,
     *     feedback_status?: string,
     *     driver_user_id?: int|string,
     *     customer_id?: int|string,
     *     is_paid?: string|bool,
     *     linked_to_shopify?: string|bool,
     *     delivery_date?: string,
     *     assignment?: string,
     *     sort?: string,
     *     per_page?: int,
     *     page?: int
     * }  $filters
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

            $query->where(function ($builder) use ($search, $like): void {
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
     * Summary counts for the daily assignment board.
     *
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

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\Order>  $query
     */
    private function constrainPendingAssignment($query): void
    {
        $query->where(function ($builder): void {
            $builder
                ->whereNull('shipment_method')
                ->orWhere(function ($inner): void {
                    $inner
                        ->where('shipment_method', OrderShipmentMethod::InHouse->value)
                        ->whereNull('driver_user_id');
                });
        });
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\Order>  $query
     */
    private function constrainAssignedFulfillment($query): void
    {
        $query->where(function ($builder): void {
            $builder
                ->where(function ($inner): void {
                    $inner
                        ->where('shipment_method', OrderShipmentMethod::InHouse->value)
                        ->whereNotNull('driver_user_id');
                })
                ->orWhere('shipment_method', OrderShipmentMethod::Bosta->value);
        });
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
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Order
    {
        return DB::transaction(function () use ($data, $actor): Order {
            $this->assertShipmentPaymentRules($data);

            $number = $this->nextNumber();
            $attributes = $this->orderAttributes($data);
            unset($attributes['feedback_status'], $attributes['feedback_note']);
            $attributes = $this->normalizePaymentState($attributes);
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

            $this->recordStatusLog($order, null, OrderStatus::New, $actor, 'Order created');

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

            $this->assertShipmentPaymentRules($merged, $order->status);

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
                $attributes = $this->normalizePaymentState($attributes, $order);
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
        if (! $order->status->isClosed()) {
            throw ValidationException::withMessages([
                'feedback_status' => ['Feedback can only be set after the order is closed.'],
            ]);
        }

        $order->update([
            'feedback_status' => $data['feedback_status'],
            'feedback_note' => filled($data['feedback_note'] ?? null) ? $data['feedback_note'] : null,
        ]);

        $this->appLogs->info($order, 'Feedback updated', $data['feedback_note'] ?? null);

        return $this->loadFull($order->refresh());
    }

    /**
     * @param  array{
     *     delivery_date?: string|null,
     *     shipment_method?: string|null,
     *     driver_user_id?: int|null,
     *     bosta_delivery_id?: string|null,
     *     bosta_tracking_number?: string|null
     * }  $payload
     */
    public function transitionStatus(
        Order $order,
        OrderStatus $to,
        User $actor,
        ?string $note = null,
        array $payload = [],
    ): Order {
        return DB::transaction(function () use ($order, $to, $actor, $note, $payload): Order {
            $from = $order->status;

            if (! $from->canTransitionTo($to)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot transition from {$from->label()} to {$to->label()}."],
                ]);
            }

            $updates = ['status' => $to];

            if ($to === OrderStatus::Confirmed) {
                $deliveryDate = $payload['delivery_date'] ?? null;
                if (blank($deliveryDate) && blank($order->delivery_date)) {
                    throw ValidationException::withMessages([
                        'delivery_date' => ['Delivery date is required when confirming an order.'],
                    ]);
                }
                if (filled($deliveryDate)) {
                    $updates['delivery_date'] = $deliveryDate;
                }

                if (array_key_exists('packaging_note', $payload)) {
                    $updates['packaging_note'] = ($payload['packaging_note'] ?? '') ?: null;
                }
                if (array_key_exists('shipment_note', $payload)) {
                    $updates['shipment_note'] = ($payload['shipment_note'] ?? '') ?: null;
                }

                // Optional shipment assignment at confirm time.
                $shipmentValue = $payload['shipment_method'] ?? null;
                if (filled($shipmentValue)) {
                    $shipment = OrderShipmentMethod::tryFrom((string) $shipmentValue);
                    if ($shipment === null) {
                        throw ValidationException::withMessages([
                            'shipment_method' => ['Invalid shipment method.'],
                        ]);
                    }

                    if ($shipment === OrderShipmentMethod::InHouse) {
                        $driverId = $payload['driver_user_id'] ?? null;
                        if (blank($driverId)) {
                            throw ValidationException::withMessages([
                                'driver_user_id' => ['Driver is required for in-house shipment.'],
                            ]);
                        }

                        $driver = User::query()->find((int) $driverId);
                        if (! $driver || $driver->role !== UserRole::Driver) {
                            throw ValidationException::withMessages([
                                'driver_user_id' => ['Selected user must have the driver role.'],
                            ]);
                        }

                        $updates['shipment_method'] = $shipment->value;
                        $updates['driver_user_id'] = (int) $driverId;
                        $updates['bosta_delivery_id'] = null;
                        $updates['bosta_tracking_number'] = null;
                    } else {
                        $updates['shipment_method'] = $shipment->value;
                        $updates['driver_user_id'] = null;
                        if (array_key_exists('bosta_delivery_id', $payload)) {
                            $updates['bosta_delivery_id'] = ($payload['bosta_delivery_id'] ?? '') ?: null;
                        }
                        if (array_key_exists('bosta_tracking_number', $payload)) {
                            $updates['bosta_tracking_number'] = ($payload['bosta_tracking_number'] ?? '') ?: null;
                        }
                    }
                }
            }

            if ($to === OrderStatus::Fulfilled) {
                $shipmentValue = $payload['shipment_method'] ?? $order->shipment_method?->value;
                $shipment = filled($shipmentValue) ? OrderShipmentMethod::tryFrom((string) $shipmentValue) : null;
                $deliveryDate = $payload['delivery_date'] ?? $order->delivery_date?->format('Y-m-d');
                $driverId = array_key_exists('driver_user_id', $payload)
                    ? $payload['driver_user_id']
                    : $order->driver_user_id;

                if ($shipment === null) {
                    throw ValidationException::withMessages([
                        'shipment_method' => ['Shipment method is required when fulfilling an order.'],
                    ]);
                }

                if (blank($deliveryDate)) {
                    throw ValidationException::withMessages([
                        'delivery_date' => ['Delivery date is required when fulfilling an order.'],
                    ]);
                }

                if ($shipment === OrderShipmentMethod::InHouse) {
                    if (blank($driverId)) {
                        throw ValidationException::withMessages([
                            'driver_user_id' => ['Driver is required for in-house fulfillment.'],
                        ]);
                    }

                    $driver = User::query()->find((int) $driverId);
                    if (! $driver || $driver->role !== UserRole::Driver) {
                        throw ValidationException::withMessages([
                            'driver_user_id' => ['Selected user must have the driver role.'],
                        ]);
                    }

                    $updates['driver_user_id'] = (int) $driverId;
                    $updates['bosta_delivery_id'] = null;
                    $updates['bosta_tracking_number'] = null;
                } else {
                    $updates['driver_user_id'] = null;
                    if (array_key_exists('bosta_delivery_id', $payload)) {
                        $updates['bosta_delivery_id'] = ($payload['bosta_delivery_id'] ?? '') ?: null;
                    }
                    if (array_key_exists('bosta_tracking_number', $payload)) {
                        $updates['bosta_tracking_number'] = ($payload['bosta_tracking_number'] ?? '') ?: null;
                    }
                }

                $updates['shipment_method'] = $shipment->value;
                $updates['delivery_date'] = $deliveryDate;
            }

            if ($to === OrderStatus::Paid) {
                $paymentValue = $payload['payment_method'] ?? $order->payment_method?->value;
                $payment = filled($paymentValue) ? OrderPaymentMethod::tryFrom((string) $paymentValue) : null;

                $mergedPayment = [
                    'payment_method' => $payment?->value,
                    'shipment_method' => $updates['shipment_method'] ?? $order->shipment_method?->value,
                    'driver_user_id' => $updates['driver_user_id'] ?? $order->driver_user_id,
                ];

                if ($payment === OrderPaymentMethod::BostaCod) {
                    if (array_key_exists('bosta_cod_collected', $payload)) {
                        $mergedPayment['bosta_cod_collected'] = $payload['bosta_cod_collected'];
                    } elseif ($order->bosta_cod_collected !== null) {
                        $mergedPayment['bosta_cod_collected'] = $order->bosta_cod_collected;
                    }
                }

                $this->assertPaidRequirementsFromData($mergedPayment);

                $updates['payment_method'] = $payment->value;
                if ($payment === OrderPaymentMethod::BostaCod) {
                    $updates['bosta_cod_collected'] = (bool) $mergedPayment['bosta_cod_collected'];
                } else {
                    $updates['bosta_cod_collected'] = null;
                }
                $updates = $this->normalizePaymentState($updates, $order, forcePaid: true);
            }

            $wasPaid = (bool) $order->is_paid;
            $order->update($updates);
            $this->recordStatusLog($order, $from, $to, $actor, $note);

            if ($to === OrderStatus::Paid && ! $wasPaid) {
                $this->appLogs->info($order, 'Payment marked as paid', null, $actor);
            }

            return $this->loadFull($order->refresh());
        });
    }

    /**
     * Transition many orders to the same status with a shared payload.
     *
     * @param  list<int|string>  $orderIds
     * @param  array{
     *     delivery_date?: string|null,
     *     shipment_method?: string|null,
     *     driver_user_id?: int|null,
     *     bosta_delivery_id?: string|null,
     *     bosta_tracking_number?: string|null,
     *     payment_method?: string|null,
     *     bosta_cod_collected?: bool|null
     * }  $payload
     * @return list<Order>
     */
    public function bulkTransitionStatus(
        array $orderIds,
        OrderStatus $to,
        User $actor,
        ?string $note = null,
        array $payload = [],
    ): array {
        $ids = collect($orderIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return DB::transaction(function () use ($ids, $to, $actor, $note, $payload): array {
            $orders = Order::query()
                ->whereIn('id', $ids)
                ->get();

            if ($orders->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'order_ids' => ['One or more selected orders were not found.'],
                ]);
            }

            foreach ($orders as $order) {
                if ($actor->cannot('update', $order)) {
                    throw ValidationException::withMessages([
                        'order_ids' => ['You are not allowed to update one or more selected orders.'],
                    ]);
                }
            }

            $statuses = $orders->map(fn (Order $order) => $order->status->value)->unique()->values();
            if ($statuses->count() !== 1) {
                throw ValidationException::withMessages([
                    'order_ids' => ['All selected orders must share the same status.'],
                ]);
            }

            if ($to === OrderStatus::Paid) {
                $shipments = $orders
                    ->map(fn (Order $order) => $order->shipment_method?->value)
                    ->unique()
                    ->values();

                if ($shipments->count() !== 1) {
                    throw ValidationException::withMessages([
                        'order_ids' => ['All selected orders must share the same shipment method to mark as paid.'],
                    ]);
                }
            }

            foreach ($orders as $order) {
                if (! $order->status->canTransitionTo($to)) {
                    throw ValidationException::withMessages([
                        'status' => ["Cannot transition {$order->name} from {$order->status->label()} to {$to->label()}."],
                    ]);
                }
            }

            $updated = [];
            foreach ($orders as $order) {
                $updated[] = $this->transitionStatus($order, $to, $actor, $note, $payload);
            }

            return $updated;
        });
    }

    public function delete(Order $order): void
    {
        if (! in_array($order->status, [OrderStatus::New, OrderStatus::CancelledOnConfirmation], true)) {
            throw ValidationException::withMessages([
                'order' => ['Only new or cancelled-on-confirmation orders can be deleted.'],
            ]);
        }

        DB::transaction(function () use ($order): void {
            $this->appLogs->info($order, 'Order deleted', $order->displayLabel());
            $order->items()->delete();
            $order->delete();
        });
    }

    public function addComment(Order $order, string $description, User $actor): Order
    {
        $description = trim($description);
        if ($description === '') {
            throw ValidationException::withMessages([
                'description' => ['Comment cannot be empty.'],
            ]);
        }

        $this->appLogs->comment($order, $description, $actor);

        return $this->loadFull($order->refresh());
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
            'subtotal_price',
            'total_discounts',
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

        foreach (['shopify_gid', 'shopify_order_number', 'shopify_ordered_at', 'bosta_delivery_id', 'bosta_tracking_number', 'note', 'packaging_note', 'shipment_note', 'feedback_note'] as $nullable) {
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
            if (($attributes['shipment_method'] ?? null) !== OrderShipmentMethod::InHouse->value) {
                // keep explicit driver only for in_house; clear when switching away
                if (($attributes['shipment_method'] ?? null) === OrderShipmentMethod::Bosta->value) {
                    $attributes['driver_user_id'] = null;
                }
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
     * Derive is_paid from payment method / COD / explicit flag.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalizePaymentState(
        array $attributes,
        ?Order $order = null,
        bool $forcePaid = false,
    ): array {
        $methodValue = array_key_exists('payment_method', $attributes)
            ? $attributes['payment_method']
            : $order?->payment_method?->value;

        $payment = filled($methodValue)
            ? OrderPaymentMethod::tryFrom((string) $methodValue)
            : null;

        $explicitIsPaid = array_key_exists('is_paid', $attributes)
            ? filter_var($attributes['is_paid'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : null;

        $codCollected = array_key_exists('bosta_cod_collected', $attributes)
            ? $attributes['bosta_cod_collected']
            : $order?->bosta_cod_collected;

        if ($payment !== OrderPaymentMethod::BostaCod && array_key_exists('payment_method', $attributes)) {
            $attributes['bosta_cod_collected'] = null;
            $codCollected = null;
        }

        if ($forcePaid) {
            $attributes['is_paid'] = true;

            return $attributes;
        }

        if ($payment?->marksPaidByDefault()) {
            if ($explicitIsPaid === false) {
                throw ValidationException::withMessages([
                    'is_paid' => ['Shopify prepaid orders are always marked as paid.'],
                ]);
            }
            $attributes['is_paid'] = true;
            $attributes['bosta_cod_collected'] = null;

            return $attributes;
        }

        $previousMethod = $order?->payment_method?->value;
        $methodChanged = array_key_exists('payment_method', $attributes)
            && (string) ($attributes['payment_method'] ?? '') !== (string) ($previousMethod ?? '');

        if ($payment === OrderPaymentMethod::BostaCod) {
            if ($codCollected === true || $codCollected === 1 || $codCollected === '1') {
                $attributes['is_paid'] = true;
            } elseif ($codCollected === false || $codCollected === 0 || $codCollected === '0') {
                $attributes['is_paid'] = false;
            } elseif ($explicitIsPaid !== null) {
                $attributes['is_paid'] = $explicitIsPaid;
            } elseif ($methodChanged) {
                $attributes['is_paid'] = false;
            }

            return $attributes;
        }

        if ($explicitIsPaid !== null) {
            $attributes['is_paid'] = $explicitIsPaid;
        } elseif ($methodChanged) {
            $attributes['is_paid'] = false;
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
     * @param  array<string, mixed>|null  $address
     * @return array<string, mixed>|null
     */
    private function normalizeAddressSnapshot(?array $address): ?array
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

    private function nextNumber(): int
    {
        $max = (int) Order::query()->max('number');

        return max(1000, $max + 1);
    }

    private function recordStatusLog(
        Order $order,
        ?OrderStatus $from,
        OrderStatus $to,
        User $actor,
        ?string $note = null,
    ): void {
        $title = $from === null
            ? 'Order created'
            : 'Order set to '.$to->label();

        $this->appLogs->info(
            $order,
            $title,
            $note,
            $actor,
            [
                'from_status' => $from?->value,
                'to_status' => $to->value,
            ],
        );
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

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertShipmentPaymentRules(array $data, ?OrderStatus $status = null): void
    {
        $shipmentValue = $data['shipment_method'] ?? null;
        $paymentValue = $data['payment_method'] ?? null;
        $shipment = filled($shipmentValue) ? OrderShipmentMethod::tryFrom((string) $shipmentValue) : null;
        $payment = filled($paymentValue) ? OrderPaymentMethod::tryFrom((string) $paymentValue) : null;

        if ($shipment === OrderShipmentMethod::InHouse) {
            $driverId = $data['driver_user_id'] ?? null;
            if (blank($driverId)) {
                // allow draft without driver until fulfill/paid; only validate role if provided
            } else {
                $driver = User::query()->find((int) $driverId);
                if (! $driver || $driver->role !== UserRole::Driver) {
                    throw ValidationException::withMessages([
                        'driver_user_id' => ['Selected user must have the driver role.'],
                    ]);
                }
            }
        }

        if ($payment !== null) {
            $allowed = OrderPaymentMethod::forShipment($shipment);
            if (! in_array($payment, $allowed, true)) {
                throw ValidationException::withMessages([
                    'payment_method' => ['Payment method is not valid for the selected shipment method.'],
                ]);
            }
        }

        if ($payment === OrderPaymentMethod::BostaCod && $shipment !== OrderShipmentMethod::Bosta) {
            throw ValidationException::withMessages([
                'payment_method' => ['Bosta COD requires Bosta shipment.'],
            ]);
        }

        if ($status === OrderStatus::Paid) {
            $this->assertPaidRequirementsFromData($data);
        }
    }

    private function assertPaidRequirements(Order $order): void
    {
        $this->assertPaidRequirementsFromData([
            'payment_method' => $order->payment_method?->value,
            'shipment_method' => $order->shipment_method?->value,
            'bosta_cod_collected' => $order->bosta_cod_collected,
            'driver_user_id' => $order->driver_user_id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertPaidRequirementsFromData(array $data): void
    {
        $paymentValue = $data['payment_method'] ?? null;
        if (blank($paymentValue)) {
            throw ValidationException::withMessages([
                'payment_method' => ['Payment method is required when marking an order as paid.'],
            ]);
        }

        $payment = OrderPaymentMethod::tryFrom((string) $paymentValue);
        $shipment = filled($data['shipment_method'] ?? null)
            ? OrderShipmentMethod::tryFrom((string) $data['shipment_method'])
            : null;

        if ($payment === null) {
            throw ValidationException::withMessages([
                'payment_method' => ['Invalid payment method.'],
            ]);
        }

        $allowed = OrderPaymentMethod::forShipment($shipment);
        if (! in_array($payment, $allowed, true)) {
            throw ValidationException::withMessages([
                'payment_method' => ['Payment method is not valid for the selected shipment method.'],
            ]);
        }

        if ($payment === OrderPaymentMethod::BostaCod && ! array_key_exists('bosta_cod_collected', $data)) {
            throw ValidationException::withMessages([
                'bosta_cod_collected' => ['Indicate whether Bosta COD was collected.'],
            ]);
        }

        if ($shipment === OrderShipmentMethod::InHouse && blank($data['driver_user_id'] ?? null)) {
            throw ValidationException::withMessages([
                'driver_user_id' => ['Driver is required for in-house paid orders.'],
            ]);
        }
    }
}
