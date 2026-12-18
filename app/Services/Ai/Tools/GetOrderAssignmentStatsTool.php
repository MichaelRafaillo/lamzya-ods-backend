<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderService;
use Illuminate\Support\Facades\Gate;

class GetOrderAssignmentStatsTool implements AiTool
{
    public function __construct(
        private readonly OrderService $orders,
    ) {}

    public function name(): string
    {
        return 'get_order_assignment_stats';
    }

    public function description(): string
    {
        return 'Get daily order assignment stats for a delivery date (pending vs assigned, in-house vs bosta). Defaults to today.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'delivery_date' => [
                    'type' => 'string',
                    'description' => 'YYYY-MM-DD delivery date. Defaults to today.',
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        if (! Gate::forUser($actor)->allows('viewAny', Order::class)) {
            return ['error' => 'Forbidden: you cannot view order assignment stats.', 'stats' => null];
        }

        $date = isset($arguments['delivery_date']) && is_string($arguments['delivery_date']) && $arguments['delivery_date'] !== ''
            ? $arguments['delivery_date']
            : now()->toDateString();

        return [
            'stats' => $this->orders->assignmentStats($date, $actor),
        ];
    }
}
