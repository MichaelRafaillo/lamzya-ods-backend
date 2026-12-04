<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1000, 999999);

        return [
            'number' => $number,
            'name' => '#'.$number,
            'shopify_gid' => null,
            'shopify_order_number' => null,
            'shopify_ordered_at' => null,
            'customer_id' => null,
            'customer_snapshot' => [
                'first_name' => fake()->firstName(),
                'last_name' => fake()->lastName(),
                'email' => fake()->safeEmail(),
                'phone' => '+20'.fake()->numerify('1#########'),
                'display_name' => fake()->name(),
            ],
            'shipping_address_snapshot' => [
                'first_name' => fake()->firstName(),
                'last_name' => fake()->lastName(),
                'address1' => fake()->streetAddress(),
                'address2' => null,
                'city' => fake()->city(),
                'province' => 'Cairo',
                'zip' => fake()->postcode(),
                'territory_code' => 'EG',
                'zone_code' => 'C',
                'country' => 'Egypt',
                'phone' => '+20'.fake()->numerify('1#########'),
            ],
            'subtotal_price' => 0,
            'total_discounts' => 0,
            'total_shipping' => 0,
            'total_tax' => 0,
            'total_price' => 0,
            'status' => OrderStatus::New,
            'shipment_method' => null,
            'payment_method' => null,
            'tags' => [],
        ];
    }

    public function linkedToShopify(): static
    {
        return $this->state(fn (array $attributes) => [
            'shopify_gid' => 'gid://shopify/Order/'.fake()->unique()->numerify('########'),
            'shopify_order_number' => (string) fake()->numberBetween(1001, 9999),
            'shopify_ordered_at' => fake()->dateTimeBetween('-30 days', 'now'),
        ]);
    }
}
