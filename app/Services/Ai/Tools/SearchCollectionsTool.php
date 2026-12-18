<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\Collection;
use App\Models\User;
use App\Services\Catalog\CollectionService;
use Illuminate\Support\Facades\Gate;

class SearchCollectionsTool implements AiTool
{
    public function __construct(
        private readonly CollectionService $collections,
    ) {}

    public function name(): string
    {
        return 'search_collections';
    }

    public function description(): string
    {
        return 'Search live product collections by name.';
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
        if (! Gate::forUser($actor)->allows('viewAny', Collection::class)) {
            return ['error' => 'Forbidden: you cannot view collections.', 'collections' => []];
        }

        $limit = max(1, min(15, (int) ($arguments['limit'] ?? 10)));
        $paginator = $this->collections->list([
            'search' => isset($arguments['search']) ? trim((string) $arguments['search']) : '',
            'per_page' => $limit,
        ]);

        $rows = collect($paginator->items())->map(fn (Collection $collection) => [
            'id' => $collection->id,
            'name' => $collection->name,
            'slug' => $collection->slug,
            'type' => $collection->type?->value ?? $collection->type,
            'products_count' => $collection->products_count ?? null,
        ])->values()->all();

        return [
            'count' => count($rows),
            'total_matched' => $paginator->total(),
            'collections' => $rows,
        ];
    }
}
