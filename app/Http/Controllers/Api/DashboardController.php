<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Admin\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboardService,
    ) {}

    public function daily(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('dashboard.view') === true, 403);

        $data = $request->validate([
            'start_date' => ['nullable', 'date', 'required_with:end_date'],
            'end_date' => ['nullable', 'date', 'required_with:start_date', 'after_or_equal:start_date'],
            'date' => ['nullable', 'date'],
        ]);

        $startDate = $data['start_date'] ?? $data['date'] ?? now()->toDateString();
        $endDate = $data['end_date'] ?? $data['date'] ?? $startDate;

        return response()->json([
            'data' => $this->dashboardService->daily($startDate, $endDate, $request->user()),
        ]);
    }
}
