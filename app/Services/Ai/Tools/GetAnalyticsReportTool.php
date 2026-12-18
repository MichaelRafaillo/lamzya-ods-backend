<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Order;
use App\Models\User;
use App\Services\Analytics\AnalyticsReportService;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class GetAnalyticsReportTool implements AiTool
{
    public function __construct(
        private readonly AnalyticsReportService $reports,
    ) {}

    public function name(): string
    {
        return 'get_analytics_report';
    }

    public function description(): string
    {
        return 'Run a named analytics report. Keys: sessions-over-time, sessions-by-device-type, total-sales-over-time, orders-over-time, conversion-over-time, average-order-value-over-time. For “today”, pass the server today’s date for both start_date and end_date (from Current time block / get_current_datetime). Defaults to last 30 days only when dates are omitted. Call list_analytics_reports first if unsure.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'report_key' => [
                    'type' => 'string',
                    'description' => 'Report key, e.g. sessions-by-device-type',
                ],
                'start_date' => ['type' => 'string'],
                'end_date' => ['type' => 'string'],
                'dimension' => [
                    'type' => 'string',
                    'description' => 'Usually day. For sessions-by-device-type use device_type or day.',
                ],
            ],
            'required' => ['report_key'],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        if (! Gate::forUser($actor)->allows('viewAny', Order::class)) {
            return ['error' => 'Forbidden: you cannot view analytics.', 'report' => null];
        }

        $key = trim((string) ($arguments['report_key'] ?? ''));
        $end = isset($arguments['end_date']) && is_string($arguments['end_date']) && $arguments['end_date'] !== ''
            ? $arguments['end_date']
            : now()->toDateString();
        $start = isset($arguments['start_date']) && is_string($arguments['start_date']) && $arguments['start_date'] !== ''
            ? $arguments['start_date']
            : now()->subDays(29)->toDateString();
        $dimension = isset($arguments['dimension']) && is_string($arguments['dimension']) && $arguments['dimension'] !== ''
            ? $arguments['dimension']
            : ($key === 'sessions-by-device-type' ? 'device_type' : 'day');

        try {
            $payload = $this->reports->run($key, $start, $end, null, $dimension);

            // Keep token usage reasonable for the model.
            if (isset($payload['rows']) && is_array($payload['rows']) && count($payload['rows']) > 40) {
                $payload['rows'] = array_slice($payload['rows'], 0, 40);
                $payload['truncated'] = true;
            }

            return ['report' => $payload];
        } catch (InvalidArgumentException) {
            return [
                'error' => 'Unknown report key.',
                'available' => array_column($this->reports->catalog(), 'key'),
                'report' => null,
            ];
        } catch (\Throwable $e) {
            return ['error' => $e->getMessage(), 'report' => null];
        }
    }
}
