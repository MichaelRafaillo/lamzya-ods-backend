<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EmailMarketingState;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstName = fake()->firstName();
        $lastName = fake()->lastName();

        return [
            'shopify_gid' => null,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => fake()->unique()->safeEmail(),
            'email_marketing_state' => fake()->randomElement(EmailMarketingState::cases()),
            'phone' => '+1'.fake()->numerify('##########'),
            'image_url' => 'https://i.pravatar.cc/150?u='.urlencode($firstName.$lastName),
            'tags' => fake()->boolean(40) ? fake()->randomElements(['vip', 'wholesale', 'newsletter', 'local'], fake()->numberBetween(1, 2)) : [],
        ];
    }

    public function linkedToShopify(): static
    {
        return $this->state(fn (array $attributes) => [
            'shopify_gid' => 'gid://shopify/Customer/'.fake()->unique()->numerify('########'),
        ]);
    }
}
