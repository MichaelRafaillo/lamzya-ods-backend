<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Order;
use App\Models\User;
use App\Services\Admin\DashboardService;
use Illuminate\Support\Facades\Gate;

class GetDashboardTool implements AiTool
{
    public function __construct(
        private readonly DashboardService $dashboard,
    ) {}

    public function name(): string
    {
        return 'get_dashboard';
    }

    public function description(): string
    {
        return 'Get the admin Operations dashboard KPIs for a date range (delivery volume, revenue, status mix, etc.). Defaults to the last 7 days.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'start_date' => [
                    'type' => 'string',
                    'description' => 'YYYY-MM-DD start date. Defaults to 6 days ago.',
                ],
                'end_date' => [
                    'type' => 'string',
                    'description' => 'YYYY-MM-DD end date. Defaults to today.',
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        if (! Gate::forUser($actor)->allows('viewAny', Order::class)) {
            return ['error' => 'Forbidden: you cannot view the dashboard.', 'dashboard' => null];
        }

        $end = isset($arguments['end_date']) && is_string($arguments['end_date']) && $arguments['end_date'] !== ''
            ? $arguments['end_date']
            : now()->toDateString();
        $start = isset($arguments['start_date']) && is_string($arguments['start_date']) && $arguments['start_date'] !== ''
            ? $arguments['start_date']
            : now()->subDays(6)->toDateString();

        return [
            'dashboard' => $this->dashboard->daily($start, $end, $actor),
        ];
    }
}
