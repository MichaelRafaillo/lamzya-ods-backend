<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Discount;
use App\Models\User;
use App\Services\Checkout\DiscountService;
use Illuminate\Support\Facades\Gate;

class SearchDiscountsTool implements AiTool
{
    public function __construct(
        private readonly DiscountService $discounts,
    ) {}

    public function name(): string
    {
        return 'search_discounts';
    }

    public function description(): string
    {
        return 'Search live discounts/promotions by code or title; optionally filter active only.';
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
        if (! Gate::forUser($actor)->allows('viewAny', Discount::class)) {
            return ['error' => 'Forbidden: you cannot view discounts.', 'discounts' => []];
        }

        $limit = max(1, min(15, (int) ($arguments['limit'] ?? 8)));
        $filters = [
            'search' => isset($arguments['search']) ? trim((string) $arguments['search']) : '',
            'per_page' => $limit,
        ];
        if (array_key_exists('is_active', $arguments)) {
            $filters['is_active'] = (bool) $arguments['is_active'];
        }

        $paginator = $this->discounts->list(array_filter($filters, fn ($v) => $v !== '' && $v !== null));

        $rows = collect($paginator->items())->map(fn (Discount $discount) => [
            'id' => $discount->id,
            'title' => $discount->title,
            'code' => $discount->code,
            'type' => $discount->type?->value ?? $discount->type,
            'method' => $discount->method?->value ?? $discount->method,
            'value' => $discount->value,
            'is_active' => (bool) $discount->is_active,
            'starts_at' => $discount->starts_at?->toIso8601String(),
            'ends_at' => $discount->ends_at?->toIso8601String(),
        ])->values()->all();

        return [
            'count' => count($rows),
            'total_matched' => $paginator->total(),
            'discounts' => $rows,
        ];
    }
}
