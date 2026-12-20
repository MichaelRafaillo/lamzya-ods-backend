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
        $firstName = fake()->randomElement(['Nour', 'Farida', 'Youssef', 'Mariam', 'Omar', 'Salma', 'Laila', 'Karim', 'Dina', 'Hana']);
        $lastName = fake()->randomElement(['Hassan', 'Kamal', 'Adel', 'Fathy', 'Ibrahim', 'Mostafa', 'Nabil', 'Samir']);

        return [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => fake()->unique()->safeEmail(),
            'email_marketing_state' => fake()->randomElement(EmailMarketingState::cases()),
            'phone' => '+2010'.fake()->numerify('#######'),
            'image_url' => 'https://i.pravatar.cc/150?u='.urlencode($firstName.$lastName),
            'tags' => fake()->boolean(40) ? fake()->randomElements(['vip', 'wholesale', 'newsletter', 'repeat'], fake()->numberBetween(1, 2)) : [],
        ];
    }
}
