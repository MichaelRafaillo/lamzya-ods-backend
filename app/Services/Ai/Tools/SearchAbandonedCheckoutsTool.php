<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Order;
use App\Models\User;
use App\Services\Checkout\AbandonedCheckoutService;
use Illuminate\Support\Facades\Gate;

class SearchAbandonedCheckoutsTool implements AiTool
{
    public function __construct(
        private readonly AbandonedCheckoutService $abandoned,
    ) {}

    public function name(): string
    {
        return 'search_abandoned_checkouts';
    }

    public function description(): string
    {
        return 'List recent abandoned storefront checkouts (cart recovery candidates).';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => ['type' => 'string'],
                'limit' => ['type' => 'integer'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        // Same staff gate as abandoned checkout admin screens (order viewers).
        if (! Gate::forUser($actor)->allows('viewAny', Order::class)) {
            return ['error' => 'Forbidden: you cannot view abandoned checkouts.', 'abandoned_checkouts' => []];
        }

        $limit = max(1, min(15, (int) ($arguments['limit'] ?? 8)));
        $paginator = $this->abandoned->list([
            'search' => isset($arguments['search']) ? trim((string) $arguments['search']) : '',
            'per_page' => $limit,
        ]);

        $rows = collect($paginator->items())->map(function ($cart): array {
            $name = trim(($cart->first_name ?? '').' '.($cart->last_name ?? ''));

            return [
                'id' => $cart->id,
                'name' => $name !== '' ? $name : null,
                'email' => $cart->email,
                'phone' => $cart->phone,
                'items_count' => $cart->items_count ?? null,
                'recovery_status' => $cart->recovery_status?->value ?? $cart->recovery_status,
                'updated_at' => $cart->updated_at?->toIso8601String(),
            ];
        })->values()->all();

        return [
            'count' => count($rows),
            'total_matched' => $paginator->total(),
            'abandoned_checkouts' => $rows,
        ];
    }
}
