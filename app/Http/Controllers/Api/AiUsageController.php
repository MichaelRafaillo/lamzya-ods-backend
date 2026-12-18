<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\IndexAiUsageRequest;
use App\Models\AiUsageEvent;
use App\Services\Ai\AiUsageService;
use Illuminate\Http\JsonResponse;

class AiUsageController extends Controller
{
    public function __construct(
        private readonly AiUsageService $usage,
    ) {}

    public function overview(IndexAiUsageRequest $request): JsonResponse
    {
        $this->authorize('viewAny', AiUsageEvent::class);

        $payload = $this->usage->overview($request->validated());

        return response()->json([
            'data' => [
                'summary' => $payload['summary'],
                'daily' => $payload['daily'],
                'by_user' => $payload['by_user'],
                'by_model' => $payload['by_model'],
                'platform' => $payload['platform'],
            ],
            'meta' => $payload['meta'],
        ]);
    }
}
