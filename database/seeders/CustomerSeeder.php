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

        foreach ($this->customers() as $sample) {
            $existing = Customer::query()->where('email', $sample['email'])->first();

            if ($existing) {
                $service->update($existing, $sample);

                continue;
            }

            $service->create($sample);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function customers(): array
    {
        $rows = [
            ['Nour', 'Hassan', 'nour.hassan', 'subscribed', ['vip', 'repeat'], 'Zamalek', 'Cairo', 'C', '12 Brazil Street'],
            ['Farida', 'Kamal', 'farida.kamal', 'subscribed', ['newsletter'], 'Maadi', 'Cairo', 'C', '9 Road 9'],
            ['Youssef', 'Adel', 'youssef.adel', 'not_subscribed', ['local'], 'Nasr City', 'Cairo', 'C', '18 Abbas El Akkad'],
            ['Mariam', 'Fathy', 'mariam.fathy', 'subscribed', ['vip'], 'Heliopolis', 'Cairo', 'C', '22 Baghdad Street'],
            ['Omar', 'Sherif', 'omar.sherif', 'pending', [], 'Dokki', 'Giza', 'GZ', '5 Tahrir Street'],
            ['Salma', 'Ibrahim', 'salma.ibrahim', 'subscribed', ['newsletter', 'bridal'], 'New Cairo', 'Cairo', 'C', 'South 90 Street'],
            ['Hassan', 'Mahmoud', 'hassan.mahmoud', 'unsubscribed', [], 'Mohandessin', 'Giza', 'GZ', '14 Gameat El Dowal'],
            ['Laila', 'Mostafa', 'laila.mostafa', 'subscribed', ['repeat'], 'Sheikh Zayed', 'Giza', 'GZ', 'Beverly Hills'],
            ['Karim', 'Nabil', 'karim.nabil', 'not_subscribed', ['mens'], '6th of October', 'Giza', 'GZ', 'Hosary Square'],
            ['Dina', 'Samir', 'dina.samir', 'subscribed', ['vip', 'wholesale'], 'Smouha', 'Alexandria', 'ALX', 'Fawzy Moaz Street'],
            ['Ahmed', 'Lotfy', 'ahmed.lotfy', 'subscribed', [], 'Stanley', 'Alexandria', 'ALX', 'Corniche'],
            ['Hana', 'Younes', 'hana.younes', 'subscribed', ['newsletter'], 'Mansoura', 'Dakahlia', 'DK', 'El Galaa Street'],
            ['Mostafa', 'Galal', 'mostafa.galal', 'not_subscribed', [], 'Tanta', 'Gharbia', 'GH', 'El Bahr Street'],
            ['Rana', 'Ashraf', 'rana.ashraf', 'subscribed', ['repeat'], 'Zagazig', 'Sharqia', 'SHR', 'El Gamaa Street'],
            ['Tarek', 'Fawzy', 'tarek.fawzy', 'invalid', [], 'Ismailia', 'Ismailia', 'IS', 'Thawra Street'],
            ['Yasmin', 'Ragab', 'yasmin.ragab', 'subscribed', ['bridal'], 'Port Said', 'Port Said', 'PTS', 'Palestine Street'],
            ['Mahmoud', 'Selim', 'mahmoud.selim', 'not_subscribed', [], 'Suez', 'Suez', 'SUZ', 'El Geish Street'],
            ['Nada', 'Hegazy', 'nada.hegazy', 'subscribed', ['newsletter'], 'Assiut', 'Assiut', 'AST', 'El Gomhouria'],
            ['Amr', 'Zaki', 'amr.zaki', 'unsubscribed', [], 'Luxor', 'Luxor', 'LX', 'Khaled Ibn El Walid'],
            ['Malak', 'Shawky', 'malak.shawky', 'subscribed', ['vip'], 'Aswan', 'Aswan', 'ASN', 'Corniche El Nile'],
            ['Seif', 'Hamdy', 'seif.hamdy', 'pending', [], 'Fayoum', 'Fayoum', 'FYM', 'Bahr Street'],
            ['Jana', 'Osama', 'jana.osama', 'subscribed', [], 'Minya', 'Minya', 'MN', 'Corniche'],
            ['Ziad', 'Magdy', 'ziad.magdy', 'not_subscribed', ['mens'], 'Kafr El Sheikh', 'Kafr El Sheikh', 'KFS', 'El Galaa'],
            ['Farah', 'Ezzat', 'farah.ezzat', 'subscribed', ['newsletter'], 'Damietta', 'Damietta', 'DT', 'Corniche El Nile'],
        ];

        $out = [];
        foreach ($rows as $i => $row) {
            [$first, $last, $handle, $marketing, $tags, $city, $province, $zone, $street] = $row;
            $phone = '+2010'.str_pad((string) (1200000 + $i), 7, '0', STR_PAD_LEFT);

            $out[] = [
                'first_name' => $first,
                'last_name' => $last,
                'email' => $handle.'@example.com',
                'email_marketing_state' => EmailMarketingState::from($marketing),
                'phone' => $phone,
                'tags' => $tags,
                'addresses' => [
                    [
                        'first_name' => $first,
                        'last_name' => $last,
                        'address1' => $street,
                        'city' => $city,
                        'province' => $province,
                        'zip' => (string) (11511 + $i),
                        'territory_code' => 'EG',
                        'zone_code' => $zone,
                        'country' => 'Egypt',
                        'phone_number' => $phone,
                        'is_default' => true,
                    ],
                ],
            ];
        }

        return $out;
    }
}
