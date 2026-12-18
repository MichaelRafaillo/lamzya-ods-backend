<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\CustomerSegment;
use App\Models\User;
use App\Services\Customers\CustomerSegmentService;
use Illuminate\Support\Facades\Gate;

class SearchSegmentsTool implements AiTool
{
    public function __construct(
        private readonly CustomerSegmentService $segments,
    ) {}

    public function name(): string
    {
        return 'search_customer_segments';
    }

    public function description(): string
    {
        return 'Search live customer segments (name, membership count, system flag).';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'search' => ['type' => 'string'],
                'limit' => ['type' => 'integer'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        if (! Gate::forUser($actor)->allows('viewAny', CustomerSegment::class)) {
            return ['error' => 'Forbidden: you cannot view segments.', 'segments' => []];
        }

        $limit = max(1, min(15, (int) ($arguments['limit'] ?? 10)));
        $paginator = $this->segments->list([
            'search' => isset($arguments['search']) ? trim((string) $arguments['search']) : '',
            'per_page' => $limit,
        ]);

        $rows = collect($paginator->items())->map(fn (CustomerSegment $segment) => [
            'id' => $segment->id,
            'name' => $segment->name,
            'description' => $segment->description,
            'is_system' => (bool) ($segment->is_system ?? false),
            'customers_count' => $segment->customers_count ?? null,
        ])->values()->all();

        return [
            'count' => count($rows),
            'total_matched' => $paginator->total(),
            'segments' => $rows,
        ];
    }
}
