<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\IndexAiAuditLogRequest;
use App\Http\Resources\AiAuditLogResource;
use App\Models\AiAuditLog;
use App\Services\Ai\AiAuditLogService;
use Illuminate\Http\JsonResponse;

class AiAuditLogController extends Controller
{
    public function __construct(
        private readonly AiAuditLogService $auditLogs,
    ) {}

    public function index(IndexAiAuditLogRequest $request): JsonResponse
    {
        $this->authorize('viewAny', AiAuditLog::class);

        $paginator = $this->auditLogs->list($request->validated());

        return response()->json([
            'data' => AiAuditLogResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'events' => $this->auditLogs->knownEvents(),
            ],
        ]);
    }
}
