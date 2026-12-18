<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\ShippingRate;
use App\Models\User;
use App\Services\Checkout\ShippingRateService;
use Illuminate\Support\Facades\Gate;

class SearchShippingRatesTool implements AiTool
{
    public function __construct(
        private readonly ShippingRateService $shippingRates,
    ) {}

    public function name(): string
    {
        return 'search_shipping_rates';
    }

    public function description(): string
    {
        return 'List/search live shipping rates (name, code, price, method, zones).';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => ['type' => 'string'],
                'is_active' => ['type' => 'boolean'],
                'limit' => ['type' => 'integer'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        if (! Gate::forUser($actor)->allows('viewAny', ShippingRate::class)) {
            return ['error' => 'Forbidden: you cannot view shipping rates.', 'shipping_rates' => []];
        }

        $limit = max(1, min(20, (int) ($arguments['limit'] ?? 15)));
        $filters = [
            'search' => isset($arguments['search']) ? trim((string) $arguments['search']) : '',
            'per_page' => $limit,
        ];
        if (array_key_exists('is_active', $arguments)) {
            $filters['is_active'] = (bool) $arguments['is_active'];
        }

        $paginator = $this->shippingRates->list(array_filter($filters, fn ($v) => $v !== '' && $v !== null));

        $rows = collect($paginator->items())->map(fn (ShippingRate $rate) => [
            'id' => $rate->id,
            'name' => $rate->name,
            'code' => $rate->code,
            'shipment_method' => $rate->shipment_method?->value ?? $rate->shipment_method,
            'price' => (float) $rate->price,
            'free_shipping_threshold' => $rate->free_shipping_threshold !== null ? (float) $rate->free_shipping_threshold : null,
            'territory_code' => $rate->territory_code,
            'zone_codes' => $rate->zone_codes,
            'is_active' => (bool) $rate->is_active,
        ])->values()->all();

        return [
            'count' => count($rows),
            'total_matched' => $paginator->total(),
            'shipping_rates' => $rows,
        ];
    }
}
