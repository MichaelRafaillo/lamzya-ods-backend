<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\AppLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderLifecycleService
{
    public function __construct(
        private readonly OrderQueryService $queryService,
        private readonly OrderFulfillmentValidator $validator,
        private readonly OrderInventoryService $orderInventory,
        private readonly AppLogService $appLogs,
    ) {}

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

        return $this->queryService->loadFull($order->refresh());
    }

    /**
     * @param  array<string, mixed>  $payload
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
                $updates = array_merge($updates, $this->prepareConfirmUpdates($order, $payload));
            }

            if ($to === OrderStatus::Fulfilled) {
                $updates = array_merge($updates, $this->prepareFulfillUpdates($order, $payload));
            }

            if ($to === OrderStatus::Paid) {
                $updates = array_merge($updates, $this->preparePaidUpdates($order, $updates, $payload));
            }

            $wasPaid = (bool) $order->is_paid;
            $order->update($updates);

            $this->orderInventory->handleStatusTransition($order, $to, $actor);
            $this->recordStatusLog($order, $from, $to, $actor, $note);

            if ($to === OrderStatus::Paid && ! $wasPaid) {
                $this->appLogs->info($order, 'Payment marked as paid', null, $actor);
            }

            return $this->queryService->loadFull($order->refresh());
        });
    }

    /**
     * @param  list<int|string>  $orderIds
     * @param  array<string, mixed>  $payload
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
            $orders = Order::query()->whereIn('id', $ids)->get();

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

    public function delete(Order $order, ?User $actor = null): void
    {
        if (! in_array($order->status, [OrderStatus::New, OrderStatus::CancelledOnConfirmation], true)) {
            throw ValidationException::withMessages([
                'order' => ['Only new or cancelled-on-confirmation orders can be deleted.'],
            ]);
        }

        DB::transaction(function () use ($order, $actor): void {
            $this->orderInventory->releaseBeforeDelete($order, $actor);
            $this->appLogs->info($order, 'Order deleted', $order->displayLabel(), $actor);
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

        return $this->queryService->loadFull($order->refresh());
    }

    public function recordStatusLog(
        Order $order,
        ?OrderStatus $from,
        OrderStatus $to,
        ?User $actor = null,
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
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function prepareConfirmUpdates(Order $order, array $payload): array
    {
        $updates = [];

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

        return $updates;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function prepareFulfillUpdates(Order $order, array $payload): array
    {
        $updates = [];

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

        return $updates;
    }

    /**
     * @param  array<string, mixed>  $updates
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function preparePaidUpdates(Order $order, array $updates, array $payload): array
    {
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

        $this->validator->assertPaidRequirementsFromData($mergedPayment);

        $updates['payment_method'] = $payment->value;
        if ($payment === OrderPaymentMethod::BostaCod) {
            $updates['bosta_cod_collected'] = (bool) $mergedPayment['bosta_cod_collected'];
        } else {
            $updates['bosta_cod_collected'] = null;
        }

        return $this->validator->normalizePaymentState($updates, $order, forcePaid: true);
    }
}
