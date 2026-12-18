<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\IngestAnalyticsEventsRequest;
use App\Models\Customer;
use App\Services\Analytics\AnalyticsIngestionService;
use Illuminate\Http\JsonResponse;

class StorefrontAnalyticsController extends Controller
{
    public function __construct(
        private readonly AnalyticsIngestionService $ingestion,
    ) {}

    public function store(IngestAnalyticsEventsRequest $request): JsonResponse
    {
        $user = $request->user('sanctum');
        $customerId = $user instanceof Customer ? $user->id : null;
        $accepted = $this->ingestion->ingestBatch(
            $request->validated('events'),
            $request->header('X-Cart-Token'),
            $customerId,
        );

        return response()->json([
            'data' => [
                'accepted' => $accepted,
            ],
        ], 202);
    }
}
