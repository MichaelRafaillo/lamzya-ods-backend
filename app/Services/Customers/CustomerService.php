<?php

declare(strict_types=1);

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Services\Admin\AppLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CustomerService
{
    public function __construct(
        private readonly AppLogService $appLogs,
    ) {}

    /**
     * @param  array{
     *     search?: string,
     *     email_marketing_state?: string,
     *     linked_to_shopify?: string|bool,
     *     per_page?: int
     * }  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = Customer::query()
            ->with(['defaultAddress', 'addresses'])
            ->latest();

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('shopify_gid', 'like', "%{$search}%");

                if (str_contains($search, ' ') === false) {
                    $builder->orWhereJsonContains('tags', $search);
                }
            });
        }

        if (! empty($filters['email_marketing_state'])) {
            $query->where('email_marketing_state', $filters['email_marketing_state']);
        }

        if (array_key_exists('linked_to_shopify', $filters) && $filters['linked_to_shopify'] !== null && $filters['linked_to_shopify'] !== '') {
            $linked = filter_var($filters['linked_to_shopify'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($linked === true) {
                $query->whereNotNull('shopify_gid');
            } elseif ($linked === false) {
                $query->whereNull('shopify_gid');
            }
        }

        $perPage = (int) ($filters['per_page'] ?? 15);

        return $query->paginate(max(1, min($perPage, 100)));
    }

    /**
     * @return list<array{id: int, display_name: string, email: ?string}>
     */
    public function options(): array
    {
        return Customer::query()
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->map(fn (Customer $customer) => [
                'id' => $customer->id,
                'display_name' => $customer->display_name,
                'email' => $customer->email,
            ])
            ->all();
    }

    public function loadFull(Customer $customer): Customer
    {
        return $customer->load(['addresses', 'defaultAddress']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Customer
    {
        return DB::transaction(function () use ($data): Customer {
            $customer = Customer::query()->create($this->customerAttributes($data));

            $this->syncAddresses($customer, $data['addresses'] ?? []);

            $this->appLogs->info($customer, 'Customer created', $customer->display_name);

            return $this->loadFull($customer->refresh());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data): Customer {
            $customer->update($this->customerAttributes($data));

            if (array_key_exists('addresses', $data)) {
                $this->syncAddresses($customer, $data['addresses'] ?? []);
            }

            $this->appLogs->info($customer, 'Customer updated', $customer->display_name);

            return $this->loadFull($customer->refresh());
        });
    }

    public function delete(Customer $customer): void
    {
        DB::transaction(function () use ($customer): void {
            $this->appLogs->info($customer, 'Customer deleted', $customer->display_name);
            $customer->update(['default_address_id' => null]);
            $customer->addresses()->delete();
            $customer->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function customerAttributes(array $data): array
    {
        $attributes = Arr::only($data, [
            'shopify_gid',
            'first_name',
            'last_name',
            'email',
            'email_marketing_state',
            'phone',
            'image_url',
            'tags',
        ]);

        if (array_key_exists('shopify_gid', $attributes) && $attributes['shopify_gid'] === '') {
            $attributes['shopify_gid'] = null;
        }

        if (array_key_exists('email', $attributes) && $attributes['email'] === '') {
            $attributes['email'] = null;
        }

        if (array_key_exists('phone', $attributes) && $attributes['phone'] === '') {
            $attributes['phone'] = null;
        }

        if (array_key_exists('image_url', $attributes) && $attributes['image_url'] === '') {
            $attributes['image_url'] = null;
        }

        if (array_key_exists('tags', $attributes)) {
            $tags = $attributes['tags'] ?? [];
            if (is_string($tags)) {
                $tags = array_filter(array_map('trim', explode(',', $tags)));
            }
            $attributes['tags'] = array_values(array_unique(array_filter(
                array_map(fn ($tag) => is_string($tag) ? trim($tag) : '', (array) $tags),
                fn (string $tag): bool => $tag !== '',
            )));
        }

        return $attributes;
    }

    /**
     * @param  list<array<string, mixed>>  $addresses
     */
    private function syncAddresses(Customer $customer, array $addresses): void
    {
        $existingIds = $customer->addresses()->pluck('id')->all();
        $keptIds = [];
        $defaultAddressId = null;

        foreach ($addresses as $addressData) {
            if (! is_array($addressData)) {
                continue;
            }

            $payload = Arr::only($addressData, [
                'shopify_gid',
                'first_name',
                'last_name',
                'company',
                'address1',
                'address2',
                'city',
                'province',
                'zip',
                'territory_code',
                'zone_code',
                'country',
                'phone_number',
            ]);

            if (($payload['shopify_gid'] ?? '') === '') {
                $payload['shopify_gid'] = null;
            }

            if (filled($payload['territory_code'] ?? null)) {
                $payload['territory_code'] = strtoupper((string) $payload['territory_code']);
            }

            if (filled($payload['zone_code'] ?? null)) {
                $payload['zone_code'] = strtoupper((string) $payload['zone_code']);
            }

            $isDefault = (bool) ($addressData['is_default'] ?? false);
            $payload['is_default'] = false;

            $addressId = isset($addressData['id']) ? (int) $addressData['id'] : null;

            if ($addressId && in_array($addressId, $existingIds, true)) {
                /** @var CustomerAddress $address */
                $address = $customer->addresses()->whereKey($addressId)->firstOrFail();
                $address->update($payload);
            } else {
                /** @var CustomerAddress $address */
                $address = $customer->addresses()->create($payload);
            }

            $keptIds[] = $address->id;

            if ($isDefault) {
                $defaultAddressId = $address->id;
            }
        }

        $customer->addresses()
            ->whereNotIn('id', $keptIds)
            ->get()
            ->each(function (CustomerAddress $address) use ($customer): void {
                if ($customer->default_address_id === $address->id) {
                    $customer->update(['default_address_id' => null]);
                }
                $address->delete();
            });

        if ($defaultAddressId === null && $keptIds !== []) {
            $defaultAddressId = $keptIds[0];
        }

        $customer->addresses()->update(['is_default' => false]);

        if ($defaultAddressId !== null) {
            $customer->addresses()->whereKey($defaultAddressId)->update(['is_default' => true]);
            $customer->update(['default_address_id' => $defaultAddressId]);
        } else {
            $customer->update(['default_address_id' => null]);
        }
    }
}
