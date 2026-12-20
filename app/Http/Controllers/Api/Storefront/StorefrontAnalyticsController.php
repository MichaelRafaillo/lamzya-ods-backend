<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\IngestAnalyticsEventsRequest;
use App\Models\Customer;
use App\Services\Analytics\AnalyticsIngestionService;
use App\Services\SalesChannels\Tracking\CommerceEventBus;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class StorefrontAnalyticsController extends Controller
{
    public function __construct(
        private readonly AnalyticsIngestionService $ingestion,
        private readonly CommerceEventBus $commerceEventBus,
    ) {}

    public function store(IngestAnalyticsEventsRequest $request): JsonResponse
    {
        $user = $request->user('sanctum');
        $customerId = $user instanceof Customer ? $user->id : null;
        $events = $request->validated('events');
        $accepted = $this->ingestion->ingestBatch(
            $events,
            $request->header('X-Cart-Token'),
            $customerId,
        );

        try {
            $this->commerceEventBus->emitFromStorefrontEvents($events, [
                'client_ip_address' => $request->ip(),
                'client_user_agent' => $request->userAgent(),
                'customer_id' => $customerId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Storefront CAPI forward failed', ['error' => $e->getMessage()]);
        }

        return response()->json([
            'data' => [
                'accepted' => $accepted,
            ],
        ], 202);
    }
}
