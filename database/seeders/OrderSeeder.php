<?php

declare(strict_types=1);

namespace Database\Seeders;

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
    private const ORDER_COUNT = 56;

    /**
     * @var list<array{city: string, province: string, address1: string}>
     */
    private const ADDRESSES = [
        ['city' => 'Cairo', 'province' => 'Cairo', 'address1' => '12 Nile Street'],
        ['city' => 'Nasr City', 'province' => 'Cairo', 'address1' => '88 Abbas El Akkad'],
        ['city' => 'Maadi', 'province' => 'Cairo', 'address1' => '3 Corniche El Maadi'],
        ['city' => 'Heliopolis', 'province' => 'Cairo', 'address1' => '14 Hegaz St'],
        ['city' => 'Giza', 'province' => 'Giza', 'address1' => '5 Zamalek Rd'],
        ['city' => 'Dokki', 'province' => 'Giza', 'address1' => '22 Tahrir Sq'],
        ['city' => '6th of October', 'province' => 'Giza', 'address1' => '7 Mehwar Central'],
        ['city' => 'New Cairo', 'province' => 'Cairo', 'address1' => '90 South 90 St'],
        ['city' => 'Mohandessin', 'province' => 'Giza', 'address1' => '15 Gameat El Dowal'],
        ['city' => 'Shubra', 'province' => 'Cairo', 'address1' => '41 Khalafawy St'],
    ];

    public function run(): void
    {
        $this->clearOrders();

        $service = app(OrderService::class);
        $actor = User::query()->where('role', UserRole::Administrator)->first()
            ?? User::query()->first();

        if (! $actor) {
            $this->command?->warn('No users found — skipping order seed.');

            return;
        }

        $customers = Customer::query()->orderBy('id')->get();
        $variants = ProductVariant::query()->with('product')->orderBy('id')->get();

        if ($customers->isEmpty() || $variants->isEmpty()) {
            $this->command?->warn('Need customers and product variants — skipping order seed.');

            return;
        }

        $now = Carbon::parse('2026-08-02 18:00:00', config('app.timezone'));
        $weekStart = $now->copy()->subDays(6)->startOfDay();

        $created = 0;

        for ($i = 0; $i < self::ORDER_COUNT; $i++) {
            $customer = $customers[$i % $customers->count()];
            $variant = $variants[$i % $variants->count()];
            $address = self::ADDRESSES[$i % count(self::ADDRESSES)];

            // Spread evenly across the last 7 days (week ago → today).
            $dayOffset = (int) floor($i / (self::ORDER_COUNT / 7));
            $dayOffset = min($dayOffset, 6);
            $orderedAt = $weekStart->copy()
                ->addDays($dayOffset)
                ->addHours(9 + ($i % 8))
                ->addMinutes(($i * 7) % 60);

            $qty = 1 + ($i % 3);
            $shipping = [0, 30, 40, 50, 60][$i % 5];

            $order = $service->create([
                'customer_id' => $customer->id,
                'shopify_gid' => 'gid://shopify/Order/'.(5_000_000 + $i),
                'shopify_order_number' => (string) (2001 + $i),
                'shopify_ordered_at' => $orderedAt->toDateTimeString(),
                'total_shipping' => $shipping,
                'total_discounts' => $i % 7 === 0 ? 25 : 0,
                'note' => 'Seeded new order for cycle testing ('.($i + 1).'/'.self::ORDER_COUNT.')',
                'tags' => ['seed', 'new', 'cycle-test'],
                'items' => [[
                    'variant_id' => $variant->id,
                    'quantity' => $qty,
                    'unit_price' => $variant->selling_price,
                ]],
                'shipping_address' => [
                    'first_name' => $customer->first_name ?? 'Guest',
                    'last_name' => $customer->last_name ?? 'Customer',
                    'address1' => $address['address1'],
                    'city' => $address['city'],
                    'province' => $address['province'],
                    'territory_code' => 'EG',
                    'country' => 'Egypt',
                    'phone' => $customer->phone ?? '+2010'.str_pad((string) (1000000 + $i), 7, '0', STR_PAD_LEFT),
                ],
            ], $actor);

            // Align created_at with Shopify order time so lists/trends feel realistic.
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

            $created++;
        }

        $this->command?->info("Cleared previous orders and seeded {$created} New orders ({$weekStart->toDateString()} → {$now->toDateString()}).");
    }

    private function clearOrders(): void
    {
        Schema::disableForeignKeyConstraints();

        OrderItem::query()->delete();
        AppLog::query()->where('loggable_type', Order::class)->delete();
        Order::query()->delete();

        Schema::enableForeignKeyConstraints();

        // Reset auto-increment so new seeds start clean (MySQL / SQLite).
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE orders AUTO_INCREMENT = 1');
            DB::statement('ALTER TABLE order_items AUTO_INCREMENT = 1');
            DB::statement('ALTER TABLE app_logs AUTO_INCREMENT = 1');
        } elseif ($driver === 'sqlite') {
            DB::table('sqlite_sequence')->whereIn('name', [
                'orders',
                'order_items',
                'app_logs',
            ])->delete();
        }
    }
}
