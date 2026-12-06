<?php

declare(strict_types=1);

namespace App\Services\Checkout;

use App\Models\ShippingRate;
use App\Services\Admin\AppLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ShippingRateService
{
    public function __construct(
        private readonly AppLogService $appLogs,
    ) {}

    /**
     * @param  array{search?: string, is_active?: bool|string, shipment_method?: string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = ShippingRate::query()->orderBy('sort_order')->orderBy('name');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['shipment_method'])) {
            $query->where('shipment_method', $filters['shipment_method']);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = (int) ($filters['per_page'] ?? 15);

        return $query->paginate(max(1, min($perPage, 100)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ShippingRate
    {
        return DB::transaction(function () use ($data): ShippingRate {
            $normalized = $this->normalizePayload($data);
            $rate = ShippingRate::query()->create($normalized);
            $this->appLogs->info($rate, 'Shipping rate created', $rate->name);

            return $rate;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ShippingRate $rate, array $data): ShippingRate
    {
        return DB::transaction(function () use ($rate, $data): ShippingRate {
            $rate->update($this->normalizePayload($data));
            $refreshed = $rate->refresh();
            $this->appLogs->info($refreshed, 'Shipping rate updated', $refreshed->name);

            return $refreshed;
        });
    }

    public function delete(ShippingRate $rate): void
    {
        DB::transaction(function () use ($rate): void {
            $this->appLogs->info($rate, 'Shipping rate deleted', $rate->name);
            $rate->delete();
        });
    }

    /**
     * @return list<array{
     *     rate: ShippingRate,
     *     effective_price: float,
     *     is_free: bool
     * }>
     */
    public function eligibleForAddress(?string $territoryCode, ?string $zoneCode, float $subtotal): array
    {
        $territory = strtoupper(trim((string) ($territoryCode ?: 'EG')));
        $zone = strtoupper(trim((string) ($zoneCode ?: '')));

        $rates = ShippingRate::query()
            ->where('is_active', true)
            ->where('territory_code', $territory)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $zoneMatched = [];
        $fallback = [];

        foreach ($rates as $rate) {
            $zones = array_values(array_filter(array_map(
                static fn ($z): string => strtoupper(trim((string) $z)),
                $rate->zone_codes ?? [],
            )));

            $entry = [
                'rate' => $rate,
                'effective_price' => $this->calculateFee($rate, $subtotal),
            ];
            $entry['is_free'] = $entry['effective_price'] <= 0.0;

            if ($zones === []) {
                $fallback[] = $entry;

                continue;
            }

            if ($zone !== '' && in_array($zone, $zones, true)) {
                $zoneMatched[] = $entry;
            }
        }

        return $zoneMatched !== [] ? $zoneMatched : $fallback;
    }

    public function calculateFee(ShippingRate $rate, float $subtotal): float
    {
        if ($rate->free_shipping_threshold !== null && $subtotal >= (float) $rate->free_shipping_threshold) {
            return 0.0;
        }

        return max(0.0, round((float) $rate->price, 2));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePayload(array $data): array
    {
        if (array_key_exists('code', $data)) {
            $data['code'] = strtolower(trim((string) $data['code']));
        }

        if (array_key_exists('territory_code', $data) && filled($data['territory_code'])) {
            $data['territory_code'] = strtoupper(trim((string) $data['territory_code']));
        }

        if (array_key_exists('zone_codes', $data)) {
            $zones = is_array($data['zone_codes']) ? $data['zone_codes'] : [];
            $normalizedZones = array_values(array_unique(array_filter(array_map(
                static fn ($z): string => strtoupper(trim((string) $z)),
                $zones,
            ))));
            $data['zone_codes'] = $normalizedZones === [] ? null : $normalizedZones;
        }

        return $data;
    }
}
