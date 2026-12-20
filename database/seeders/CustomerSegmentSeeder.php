<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\CustomerSegment;
use App\Services\Customers\CustomerSegmentMembershipService;
use Illuminate\Database\Seeder;

class CustomerSegmentSeeder extends Seeder
{
    private const DEFAULT_SHOW = <<<'SQL'
FROM customers
SHOW customer_name, email_subscription_status, location, number_of_orders, amount_spent
SQL;

    public function run(): void
    {
        $membership = app(CustomerSegmentMembershipService::class);

        $segments = [
            [
                'name' => 'Customers who have purchased at least once',
                'description' => 'Customers with one or more orders.',
                'query_text' => self::DEFAULT_SHOW."\nWHERE number_of_orders >= 1",
            ],
            [
                'name' => 'Customers who have purchased more than once',
                'description' => 'Customers with more than one order.',
                'query_text' => self::DEFAULT_SHOW."\nWHERE number_of_orders > 1",
            ],
            [
                'name' => 'Customers who haven\'t purchased',
                'description' => 'Customers with no orders.',
                'query_text' => self::DEFAULT_SHOW."\nWHERE number_of_orders = 0",
            ],
            [
                'name' => 'Email subscribers',
                'description' => 'Customers subscribed to email marketing.',
                'query_text' => self::DEFAULT_SHOW."\nWHERE email_subscription_status = 'subscribed'",
            ],
            [
                'name' => 'Abandoned checkouts in the last 30 days',
                'description' => 'Customers with an abandoned checkout in the last 30 days.',
                'query_text' => self::DEFAULT_SHOW."\nWHERE abandoned_checkouts_last_days = 30",
            ],
            [
                'name' => 'High spenders (EGP 3,000+)',
                'description' => 'Customers who spent 3,000 EGP or more.',
                'query_text' => self::DEFAULT_SHOW."\nWHERE amount_spent >= 3000",
            ],
        ];

        foreach ($segments as $data) {
            $segment = CustomerSegment::query()->updateOrCreate(
                ['name' => $data['name'], 'is_system' => true],
                [
                    'description' => $data['description'],
                    'query_text' => $data['query_text'],
                    'show_columns' => [
                        'customer_name',
                        'email_subscription_status',
                        'location',
                        'number_of_orders',
                        'amount_spent',
                    ],
                    'is_system' => true,
                    'created_by' => null,
                ],
            );

            $membership->syncSegment($segment);
        }
    }
}
