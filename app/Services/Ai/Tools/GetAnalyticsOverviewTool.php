<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Order;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class GetAnalyticsOverviewTool implements AiTool
{
    public function __construct(
        private readonly AnalyticsService $analytics,
    ) {}

    public function name(): string
    {
        return 'get_analytics_overview';
    }

    public function description(): string
    {
        return 'Get Analytics overview KPIs (sessions, orders, sales, conversion, trends) for a date range (max 90 days). For “today”, pass start_date and end_date equal to the server today’s date from the Current time block / get_current_datetime. Defaults to last 30 days only when dates are omitted.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'start_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                'end_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        if (! Gate::forUser($actor)->allows('viewAny', Order::class)) {
            return ['error' => 'Forbidden: you cannot view analytics.', 'overview' => null];
        }

        $end = isset($arguments['end_date']) && is_string($arguments['end_date']) && $arguments['end_date'] !== ''
            ? $arguments['end_date']
            : now()->toDateString();
        $start = isset($arguments['start_date']) && is_string($arguments['start_date']) && $arguments['start_date'] !== ''
            ? $arguments['start_date']
            : now()->subDays(29)->toDateString();

        try {
            return ['overview' => $this->analytics->overview($start, $end)];
        } catch (ValidationException $e) {
            return ['error' => collect($e->errors())->flatten()->first() ?: 'Invalid date range.', 'overview' => null];
        }
    }
}
