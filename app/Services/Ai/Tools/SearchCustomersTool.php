<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Customer;
use App\Models\User;
use App\Services\Customers\CustomerService;
use Illuminate\Support\Facades\Gate;

class SearchCustomersTool implements AiTool
{
    public function __construct(
        private readonly CustomerService $customers,
    ) {}

    public function name(): string
    {
        return 'search_customers';
    }

    public function description(): string
    {
        return 'Search live customers by name, email, or phone.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => [
                    'type' => 'string',
                    'description' => 'Customer name, email, or phone.',
                ],
                'limit' => [
                    'type' => 'integer',
                    'description' => 'Max results (1-15). Default 8.',
                ],
            ],
            'required' => ['search'],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        if (! Gate::forUser($actor)->allows('viewAny', Customer::class)) {
            return ['error' => 'Forbidden: you cannot view customers.', 'customers' => []];
        }

        $limit = max(1, min(15, (int) ($arguments['limit'] ?? 8)));
        $paginator = $this->customers->list([
            'search' => trim((string) ($arguments['search'] ?? '')),
            'per_page' => $limit,
        ]);

        $customers = collect($paginator->items())->map(function (Customer $customer): array {
            return [
                'id' => $customer->id,
                'name' => trim(($customer->first_name ?? '').' '.($customer->last_name ?? '')) ?: null,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'orders_count' => $customer->orders_count ?? null,
                'email_marketing_state' => $customer->email_marketing_state?->value ?? $customer->email_marketing_state,
            ];
        })->values()->all();

        return [
            'count' => count($customers),
            'total_matched' => $paginator->total(),
            'customers' => $customers,
        ];
    }
}
