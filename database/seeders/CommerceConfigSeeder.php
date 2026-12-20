<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DiscountAppliesTo;
use App\Enums\DiscountClass;
use App\Enums\DiscountCustomerEligibility;
use App\Enums\DiscountMethod;
use App\Enums\DiscountType;
use App\Enums\OrderShipmentMethod;
use App\Models\Collection;
use App\Models\Discount;
use App\Models\ShippingRate;
use Illuminate\Database\Seeder;

class CommerceConfigSeeder extends Seeder
{
    public function run(): void
    {
        $rates = [
            [
                'code' => 'cairo-inhouse',
                'name' => 'Cairo same-day / next-day (in-house)',
                'zone_codes' => ['C', 'GZ'],
                'shipment_method' => OrderShipmentMethod::InHouse,
                'price' => 45,
                'free_shipping_threshold' => 1500,
                'estimated_days_min' => 0,
                'estimated_days_max' => 1,
                'sort_order' => 10,
            ],
            [
                'code' => 'greater-cairo-bosta',
                'name' => 'Greater Cairo — Bosta',
                'zone_codes' => ['C', 'GZ', 'KB'],
                'shipment_method' => OrderShipmentMethod::Bosta,
                'price' => 55,
                'free_shipping_threshold' => 1800,
                'estimated_days_min' => 1,
                'estimated_days_max' => 2,
                'sort_order' => 20,
            ],
            [
                'code' => 'delta-canal-bosta',
                'name' => 'Delta & Canal cities — Bosta',
                'zone_codes' => ['ALX', 'DK', 'SHR', 'GH', 'MNF', 'BH', 'KFS', 'DT', 'PTS', 'IS', 'SUZ'],
                'shipment_method' => OrderShipmentMethod::Bosta,
                'price' => 70,
                'free_shipping_threshold' => 2200,
                'estimated_days_min' => 2,
                'estimated_days_max' => 4,
                'sort_order' => 30,
            ],
            [
                'code' => 'upper-egypt-bosta',
                'name' => 'Upper Egypt — Bosta',
                'zone_codes' => ['FYM', 'BNS', 'MN', 'AST', 'SHG', 'KN', 'LX', 'ASN'],
                'shipment_method' => OrderShipmentMethod::Bosta,
                'price' => 85,
                'free_shipping_threshold' => 2500,
                'estimated_days_min' => 3,
                'estimated_days_max' => 6,
                'sort_order' => 40,
            ],
        ];

        foreach ($rates as $rate) {
            ShippingRate::query()->updateOrCreate(
                ['code' => $rate['code']],
                array_merge($rate, [
                    'territory_code' => 'EG',
                    'is_active' => true,
                ]),
            );
        }

        $welcome = Discount::query()->updateOrCreate(
            ['code' => 'WELCOME10'],
            [
                'title' => 'Welcome 10%',
                'method' => DiscountMethod::Code,
                'class' => DiscountClass::Order,
                'type' => DiscountType::Percentage,
                'applies_to' => DiscountAppliesTo::All,
                'customer_eligibility' => DiscountCustomerEligibility::All,
                'value' => 10,
                'min_subtotal' => 600,
                'max_discount_amount' => 250,
                'once_per_order' => true,
                'usage_limit' => 500,
                'is_active' => true,
                'starts_at' => now()->subDays(20),
                'ends_at' => now()->addMonths(3),
            ],
        );

        Discount::query()->updateOrCreate(
            ['code' => 'EID150'],
            [
                'title' => 'Eid EGP 150 off',
                'method' => DiscountMethod::Code,
                'class' => DiscountClass::Order,
                'type' => DiscountType::FixedAmount,
                'applies_to' => DiscountAppliesTo::All,
                'customer_eligibility' => DiscountCustomerEligibility::All,
                'value' => 150,
                'min_subtotal' => 1200,
                'once_per_order' => true,
                'is_active' => true,
                'starts_at' => now()->subDays(5),
                'ends_at' => now()->addDays(25),
            ],
        );

        Discount::query()->updateOrCreate(
            ['code' => 'FREESHIP'],
            [
                'title' => 'Free shipping over 1500',
                'method' => DiscountMethod::Code,
                'class' => DiscountClass::Shipping,
                'type' => DiscountType::Percentage,
                'applies_to' => DiscountAppliesTo::All,
                'customer_eligibility' => DiscountCustomerEligibility::All,
                'value' => 100,
                'min_subtotal' => 1500,
                'once_per_order' => true,
                'combines_with_order' => true,
                'is_active' => true,
            ],
        );

        $rings = Collection::query()->where('slug', 'rings')->first();
        $ringSale = Discount::query()->updateOrCreate(
            ['code' => 'RINGS15'],
            [
                'title' => '15% off rings',
                'method' => DiscountMethod::Automatic,
                'class' => DiscountClass::Product,
                'type' => DiscountType::Percentage,
                'applies_to' => DiscountAppliesTo::SpecificCollections,
                'customer_eligibility' => DiscountCustomerEligibility::All,
                'value' => 15,
                'once_per_order' => false,
                'is_active' => true,
                'starts_at' => now()->subDays(2),
                'ends_at' => now()->addDays(12),
            ],
        );

        if ($rings) {
            $ringSale->collections()->sync([$rings->id => ['role' => 'applies']]);
        }

        unset($welcome);
    }
}
