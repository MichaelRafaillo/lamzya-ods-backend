<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CheckoutEmailStatus;
use App\Enums\CheckoutRecoveryStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\ShippingRate;
use Illuminate\Database\Seeder;

class AbandonedCheckoutSeeder extends Seeder
{
    public function run(): void
    {
        $customers = Customer::query()->orderBy('id')->take(8)->get();
        $variants = ProductVariant::query()->where('status', 'active')->orderBy('id')->get();
        $rate = ShippingRate::query()->where('code', 'cairo-inhouse')->first();

        if ($customers->isEmpty() || $variants->isEmpty()) {
            return;
        }

        foreach ($customers as $i => $customer) {
            $token = 'seed-abandon-'.$customer->id;
            $cart = Cart::query()->updateOrCreate(
                ['token' => $token],
                [
                    'customer_id' => $customer->id,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'first_name' => $customer->first_name,
                    'last_name' => $customer->last_name,
                    'shipping_address' => [
                        'first_name' => $customer->first_name,
                        'last_name' => $customer->last_name,
                        'city' => 'Cairo',
                        'territory_code' => 'EG',
                        'phone' => $customer->phone,
                    ],
                    'shipping_rate_id' => $rate?->id,
                    'abandoned_at' => now()->subHours(6 + $i * 5),
                    'recovery_status' => CheckoutRecoveryStatus::NotRecovered,
                    'email_status' => $i % 2 === 0 ? CheckoutEmailStatus::Sent : CheckoutEmailStatus::NotSent,
                    'recovery_email_sent_at' => $i % 2 === 0 ? now()->subHours(4 + $i) : null,
                    'expires_at' => now()->addDays(7),
                    'discount_code' => $i === 0 ? 'WELCOME10' : null,
                ],
            );

            CartItem::query()->where('cart_id', $cart->id)->delete();
            CartItem::query()->create([
                'cart_id' => $cart->id,
                'variant_id' => $variants[$i % $variants->count()]->id,
                'quantity' => 1 + ($i % 2),
            ]);
        }
    }
}
