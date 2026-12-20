<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Analytics\AnalyticsReportService;
use App\Services\Analytics\AnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly AnalyticsService $analytics,
        private readonly AnalyticsReportService $reports,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('analytics.view') === true, 403);

        $startDate = (string) ($request->query('start_date') ?: $request->query('date') ?: now()->toDateString());
        $endDate = (string) ($request->query('end_date') ?: $startDate);

        return response()->json([
            'data' => $this->analytics->overview($startDate, $endDate),
        ]);
    }

    public function reports(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('analytics.view') === true, 403);

        return response()->json([
            'data' => $this->reports->catalog(),
        ]);
    }

    public function report(Request $request, string $report): JsonResponse
    {
        abort_unless($request->user()?->can('analytics.view') === true, 403);

        $startDate = (string) ($request->query('start_date') ?: $request->query('date') ?: now()->toDateString());
        $endDate = (string) ($request->query('end_date') ?: $startDate);
        $metrics = $request->query('metrics');
        $metricList = null;

        if (is_string($metrics) && $metrics !== '') {
            $metricList = array_values(array_filter(array_map('trim', explode(',', $metrics))));
        } elseif (is_array($metrics)) {
            $metricList = array_values(array_filter(array_map('strval', $metrics)));
        }

        $dimension = (string) ($request->query('dimension') ?: 'day');

        try {
            $payload = $this->reports->run($report, $startDate, $endDate, $metricList, $dimension);
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException('Analytics report not found.');
        }

        return response()->json([
            'data' => $payload,
        ]);
    }
}
