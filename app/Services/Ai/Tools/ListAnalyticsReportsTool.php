<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Order;
use App\Models\User;
use App\Services\Analytics\AnalyticsReportService;
use Illuminate\Support\Facades\Gate;

class ListAnalyticsReportsTool implements AiTool
{
    public function __construct(
        private readonly AnalyticsReportService $reports,
    ) {}

    public function name(): string
    {
        return 'list_analytics_reports';
    }

    public function description(): string
    {
        return 'List available analytics report keys/titles that get_analytics_report can run.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => (object) [],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        if (! Gate::forUser($actor)->allows('viewAny', Order::class)) {
            return ['error' => 'Forbidden: you cannot view analytics.', 'reports' => []];
        }

        return ['reports' => $this->reports->catalog()];
    }
}
