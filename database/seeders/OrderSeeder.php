<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\AppLog;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Orders\OrderService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OrderSeeder extends Seeder
{
    private const ORDER_COUNT = 72;

    public function run(): void
    {
        $this->clearOrders();

        $service = app(OrderService::class);
        $actor = User::query()->where('username', 'admin')->first()
            ?? User::query()->where('role', UserRole::Administrator)->first();
        $drivers = User::query()->where('role', UserRole::Driver)->orderBy('id')->get();

        if (! $actor) {
            $this->command?->warn('No users found — skipping order seed.');

            return;
        }

        $customers = Customer::query()->with('addresses')->orderBy('id')->get();
        $variants = ProductVariant::query()->with('product')->where('status', 'active')->orderBy('id')->get();

        if ($customers->isEmpty() || $variants->isEmpty()) {
            $this->command?->warn('Need customers and product variants — skipping order seed.');

            return;
        }

        $now = now();
        $windowStart = $now->copy()->subDays(29)->startOfDay();

        for ($i = 0; $i < self::ORDER_COUNT; $i++) {
            $customer = $customers[$i % $customers->count()];
            $variant = $variants[$i % $variants->count()];
            $second = $variants[($i + 7) % $variants->count()];
            $address = $customer->addresses->first();

            $dayOffset = (int) floor($i / (self::ORDER_COUNT / 30));
            $dayOffset = min($dayOffset, 29);
            $orderedAt = $windowStart->copy()
                ->addDays($dayOffset)
                ->addHours(10 + ($i % 9))
                ->addMinutes(($i * 11) % 60);

            $qty = 1 + ($i % 2);
            $inHouse = in_array($address?->zone_code, ['C', 'GZ'], true);
            $shipping = $inHouse ? 45 : 70;

            $items = [[
                'variant_id' => $variant->id,
                'quantity' => $qty,
                'unit_price' => $variant->selling_price,
            ]];
            if ($i % 4 === 0 && $second->id !== $variant->id) {
                $items[] = [
                    'variant_id' => $second->id,
                    'quantity' => 1,
                    'unit_price' => $second->selling_price,
                ];
            }

            $order = $service->create([
                'customer_id' => $customer->id,
                'ordered_at' => $orderedAt->toDateTimeString(),
                'total_shipping' => $shipping,
                'total_discounts' => $i % 9 === 0 ? 80 : 0,
                'discount_code' => $i % 9 === 0 ? 'WELCOME10' : null,
                'note' => $i % 6 === 0 ? 'Please gift wrap — birthday.' : null,
                'tags' => $i % 6 === 0 ? ['gift'] : ['web'],
                'items' => $items,
                'shipping_address' => [
                    'first_name' => $customer->first_name,
                    'last_name' => $customer->last_name,
                    'address1' => $address?->address1 ?? 'Cairo',
                    'city' => $address?->city ?? 'Cairo',
                    'province' => $address?->province ?? 'Cairo',
                    'territory_code' => 'EG',
                    'zone_code' => $address?->zone_code ?? 'C',
                    'country' => 'Egypt',
                    'phone' => $customer->phone,
                ],
            ], $actor);

            $this->advance($service, $order, $actor, $drivers, $i, $inHouse, $orderedAt);

            DB::table('orders')->where('id', $order->id)->update([
                'created_at' => $orderedAt,
                'updated_at' => $orderedAt,
            ]);
            DB::table('app_logs')
                ->where('loggable_type', Order::class)
                ->where('loggable_id', $order->id)
                ->update([
                    'created_at' => $orderedAt,
                    'updated_at' => $orderedAt,
                ]);
        }

        $this->command?->info('Seeded '.self::ORDER_COUNT.' jewelry orders across the last 30 days.');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $drivers
     */
    private function advance(
        OrderService $service,
        Order $order,
        User $actor,
        $drivers,
        int $index,
        bool $inHouse,
        Carbon $orderedAt,
    ): void {
        $bucket = $index % 10;
        $driver = $drivers->isNotEmpty() ? $drivers[$index % $drivers->count()] : null;

        $confirmPayload = [
            'delivery_date' => $orderedAt->copy()->addDays($inHouse ? 1 : 3)->toDateString(),
            'shipment_method' => $inHouse && $driver
                ? OrderShipmentMethod::InHouse->value
                : OrderShipmentMethod::Bosta->value,
            'payment_method' => $inHouse
                ? OrderPaymentMethod::Cash->value
                : OrderPaymentMethod::BostaCod->value,
        ];

        if ($confirmPayload['shipment_method'] === OrderShipmentMethod::InHouse->value) {
            $confirmPayload['driver_user_id'] = $driver?->id;
        } else {
            $confirmPayload['bosta_tracking_number'] = 'BST'.str_pad((string) (880000 + $index), 8, '0', STR_PAD_LEFT);
        }

        try {
            if ($bucket === 0) {
                $service->transitionStatus($order, OrderStatus::OnHold, $actor, 'Waiting on customer size confirmation.');

                return;
            }
            if ($bucket === 1) {
                $service->transitionStatus($order, OrderStatus::NoAnswer, $actor, 'CX called twice — no answer.');

                return;
            }
            if ($bucket === 2) {
                $service->transitionStatus($order, OrderStatus::CancelledOnConfirmation, $actor, 'Customer cancelled before packing.');

                return;
            }
            if ($bucket === 3) {
                return; // still New
            }

            $service->transitionStatus($order->refresh(), OrderStatus::Confirmed, $actor, 'Confirmed by CX.', $confirmPayload);

            if ($bucket === 4) {
                return;
            }

            $service->transitionStatus($order->refresh(), OrderStatus::Packaged, $actor, 'Packed in Lamzya pouch.');

            if ($bucket === 5) {
                return;
            }

            $service->transitionStatus($order->refresh(), OrderStatus::Fulfilled, $actor, 'Handed to courier.', $confirmPayload);

            if ($bucket === 6) {
                return;
            }

            if ($bucket === 7) {
                $service->transitionStatus($order->refresh(), OrderStatus::CancelledInDelivery, $actor, 'Customer refused at the door.');

                return;
            }

            $paidPayload = [
                'payment_method' => $confirmPayload['payment_method'],
            ];
            if ($confirmPayload['payment_method'] === OrderPaymentMethod::BostaCod->value) {
                $paidPayload['bosta_cod_collected'] = true;
            }
            $service->transitionStatus($order->refresh(), OrderStatus::Paid, $actor, 'Collected.', $paidPayload);
            $service->updateFeedback($order->refresh(), [
                'feedback_status' => $index % 2 === 0 ? 'positive' : 'no_answer',
                'feedback_note' => $index % 2 === 0 ? 'Loved the finish and packaging.' : null,
            ]);
        } catch (\Throwable $e) {
            $this->command?->warn('Order '.$order->id.' lifecycle skipped: '.$e->getMessage());
        }
    }

    private function clearOrders(): void
    {
        Schema::disableForeignKeyConstraints();

        OrderItem::query()->delete();
        AppLog::query()->where('loggable_type', Order::class)->delete();
        Order::query()->delete();

        Schema::enableForeignKeyConstraints();

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE orders AUTO_INCREMENT = 1');
            DB::statement('ALTER TABLE order_items AUTO_INCREMENT = 1');
        } elseif ($driver === 'sqlite') {
            DB::table('sqlite_sequence')->whereIn('name', [
                'orders',
                'order_items',
            ])->delete();
        }
    }
}
