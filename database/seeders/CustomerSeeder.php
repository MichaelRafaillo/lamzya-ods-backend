<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EmailMarketingState;
use App\Models\Customer;
use App\Services\Customers\CustomerService;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(CustomerService::class);

        $samples = [
            [
                'first_name' => 'Jane',
                'last_name' => 'Doe',
                'email' => 'jane.doe@example.com',
                'email_marketing_state' => EmailMarketingState::Subscribed,
                'phone' => '+16135551111',
                'tags' => ['vip', 'newsletter'],
                'addresses' => [
                    [
                        'first_name' => 'Jane',
                        'last_name' => 'Doe',
                        'address1' => '123 Main Street',
                        'address2' => 'Apt 4B',
                        'city' => 'Ottawa',
                        'province' => 'Ontario',
                        'zip' => 'K1A 0B1',
                        'territory_code' => 'CA',
                        'zone_code' => 'ON',
                        'country' => 'Canada',
                        'phone_number' => '+16135551111',
                        'is_default' => true,
                    ],
                    [
                        'first_name' => 'Jane',
                        'last_name' => 'Doe',
                        'company' => 'Lamzya Studio',
                        'address1' => '200 Queen Street',
                        'city' => 'Toronto',
                        'province' => 'Ontario',
                        'zip' => 'M5H 2N2',
                        'territory_code' => 'CA',
                        'zone_code' => 'ON',
                        'country' => 'Canada',
                        'is_default' => false,
                    ],
                ],
            ],
            [
                'first_name' => 'Alex',
                'last_name' => 'Rivera',
                'email' => 'alex.rivera@example.com',
                'email_marketing_state' => EmailMarketingState::NotSubscribed,
                'phone' => '+14155550123',
                'tags' => ['local'],
                'shopify_gid' => 'gid://shopify/Customer/1001',
                'addresses' => [
                    [
                        'first_name' => 'Alex',
                        'last_name' => 'Rivera',
                        'address1' => '500 Market Street',
                        'city' => 'San Francisco',
                        'province' => 'California',
                        'zip' => '94105',
                        'territory_code' => 'US',
                        'zone_code' => 'CA',
                        'country' => 'United States',
                        'phone_number' => '+14155550123',
                        'is_default' => true,
                    ],
                ],
            ],
        ];

        foreach ($samples as $sample) {
            $existing = Customer::query()->where('email', $sample['email'])->first();

            if ($existing) {
                $service->update($existing, $sample);

                continue;
            }

            $service->create($sample);
        }

        Customer::factory()
            ->count(8)
            ->create()
            ->each(function (Customer $customer): void {
                $address = $customer->addresses()->create([
                    'first_name' => $customer->first_name,
                    'last_name' => $customer->last_name,
                    'address1' => fake()->streetAddress(),
                    'city' => fake()->city(),
                    'province' => fake()->state(),
                    'zip' => fake()->postcode(),
                    'territory_code' => 'US',
                    'zone_code' => fake()->stateAbbr(),
                    'country' => 'United States',
                    'phone_number' => $customer->phone,
                    'is_default' => true,
                ]);

                $customer->update(['default_address_id' => $address->id]);
            });
    }
}
