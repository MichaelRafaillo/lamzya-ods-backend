<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsEvent;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Seeder;

class AnalyticsSeeder extends Seeder
{
    public function run(): void
    {
        AnalyticsEvent::query()->delete();

        $products = Product::query()->where('status', 'active')->with('variants')->orderBy('id')->get();
        $orders = Order::query()->orderBy('id')->get();

        if ($products->isEmpty()) {
            return;
        }

        $devices = ['mobile', 'mobile', 'mobile', 'desktop', 'tablet'];
        $paths = ['/', '/collections/necklaces', '/collections/rings', '/collections/gifts-under-800'];

        for ($i = 0; $i < 180; $i++) {
            $visitor = 'vis-'.str_pad((string) ($i % 42), 3, '0', STR_PAD_LEFT);
            $session = 'ses-'.str_pad((string) ($i % 70), 3, '0', STR_PAD_LEFT);
            $product = $products[$i % $products->count()];
            $variant = $product->variants->first();
            $occurred = now()->subDays($i % 28)->subMinutes($i * 7);
            $device = $devices[$i % count($devices)];

            AnalyticsEvent::query()->create([
                'occurred_at' => $occurred,
                'visitor_id' => $visitor,
                'session_id' => $session,
                'device_type' => $device,
                'event' => AnalyticsEventType::PageView,
                'path' => $paths[$i % count($paths)],
                'meta' => ['utm_source' => $i % 5 === 0 ? 'instagram' : 'direct'],
            ]);

            AnalyticsEvent::query()->create([
                'occurred_at' => $occurred->copy()->addMinutes(2),
                'visitor_id' => $visitor,
                'session_id' => $session,
                'device_type' => $device,
                'event' => AnalyticsEventType::ProductView,
                'path' => '/products/'.$product->slug,
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
                'meta' => ['utm_source' => $i % 5 === 0 ? 'instagram' : 'direct'],
            ]);

            if ($i % 3 === 0) {
                AnalyticsEvent::query()->create([
                    'occurred_at' => $occurred->copy()->addMinutes(4),
                    'visitor_id' => $visitor,
                    'session_id' => $session,
                    'device_type' => $device,
                    'event' => AnalyticsEventType::AddToCart,
                    'path' => '/products/'.$product->slug,
                    'product_id' => $product->id,
                    'variant_id' => $variant?->id,
                    'cart_token' => 'seed-cart-'.$session,
                ]);
            }

            if ($i % 6 === 0) {
                AnalyticsEvent::query()->create([
                    'occurred_at' => $occurred->copy()->addMinutes(8),
                    'visitor_id' => $visitor,
                    'session_id' => $session,
                    'device_type' => $device,
                    'event' => AnalyticsEventType::BeginCheckout,
                    'path' => '/checkout',
                    'cart_token' => 'seed-cart-'.$session,
                ]);
            }
        }

        foreach ($orders as $order) {
            AnalyticsEvent::query()->create([
                'occurred_at' => $order->ordered_at ?? $order->created_at,
                'visitor_id' => 'vis-ord-'.$order->id,
                'session_id' => 'ses-ord-'.$order->id,
                'device_type' => $order->id % 2 === 0 ? 'mobile' : 'desktop',
                'event' => AnalyticsEventType::Purchase,
                'path' => '/orders/'.$order->number,
                'customer_id' => $order->customer_id,
                'order_id' => $order->id,
                'meta' => ['order_number' => $order->number],
            ]);
        }
    }
}
