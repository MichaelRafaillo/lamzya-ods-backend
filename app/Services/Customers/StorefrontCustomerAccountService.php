<?php

declare(strict_types=1);

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class StorefrontCustomerAccountService
{
    /**
     * @return Collection<int, CustomerAddress>
     */
    public function listAddresses(Customer $customer): Collection
    {
        return $customer->addresses()->orderByDesc('is_default')->orderByDesc('id')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAddress(Customer $customer, array $data): CustomerAddress
    {
        return DB::transaction(function () use ($customer, $data): CustomerAddress {
            $payload = $this->normalizeAddress($data);
            $hasExisting = $customer->addresses()->exists();
            $makeDefault = ! empty($payload['is_default']) || ! $hasExisting;

            if ($makeDefault) {
                $customer->addresses()->update(['is_default' => false]);
            }

            $payload['is_default'] = $makeDefault;
            $address = $customer->addresses()->create($payload);

            if ($makeDefault) {
                $customer->update(['default_address_id' => $address->id]);
            }

            return $address->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAddress(Customer $customer, CustomerAddress $address, array $data): CustomerAddress
    {
        return DB::transaction(function () use ($customer, $address, $data): CustomerAddress {
            $payload = $this->normalizeAddress($data);

            if (! empty($payload['is_default'])) {
                $customer->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
                $customer->update(['default_address_id' => $address->id]);
            }

            $address->update($payload);

            return $address->refresh();
        });
    }

    public function deleteAddress(Customer $customer, CustomerAddress $address): void
    {
        DB::transaction(function () use ($customer, $address): void {
            $wasDefault = $customer->default_address_id === $address->id || $address->is_default;
            $address->delete();

            if ($wasDefault) {
                $next = $customer->addresses()->orderByDesc('id')->first();
                if ($next) {
                    $next->update(['is_default' => true]);
                    $customer->update(['default_address_id' => $next->id]);
                } else {
                    $customer->update(['default_address_id' => null]);
                }
            }
        });
    }

    public function listOrders(Customer $customer, int $perPage = 15): LengthAwarePaginator
    {
        return Order::query()
            ->where('customer_id', $customer->id)
            ->with(['items.variant.product'])
            ->latest('id')
            ->paginate(max(1, min($perPage, 50)));
    }

    public function findOrderByNumber(Customer $customer, int $number): ?Order
    {
        return Order::query()
            ->where('customer_id', $customer->id)
            ->where('number', $number)
            ->with(['items.variant.product'])
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeAddress(array $data): array
    {
        if (array_key_exists('territory_code', $data) && filled($data['territory_code'])) {
            $data['territory_code'] = strtoupper(trim((string) $data['territory_code']));
        }

        if (array_key_exists('zone_code', $data) && filled($data['zone_code'])) {
            $data['zone_code'] = strtoupper(trim((string) $data['zone_code']));
        }

        return $data;
    }
}
