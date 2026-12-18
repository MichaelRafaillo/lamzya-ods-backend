<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\CmsPage;
use App\Models\User;
use App\Services\CMS\CmsPageService;
use Illuminate\Support\Facades\Gate;

class SearchCmsPagesTool implements AiTool
{
    public function __construct(
        private readonly CmsPageService $pages,
    ) {}

    public function name(): string
    {
        return 'search_cms_pages';
    }

    public function description(): string
    {
        return 'Search storefront CMS pages (title, handle/slug, status).';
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
        if (! Gate::forUser($actor)->allows('viewAny', CmsPage::class)) {
            return ['error' => 'Forbidden: you cannot view CMS pages.', 'pages' => []];
        }

        $limit = max(1, min(15, (int) ($arguments['limit'] ?? 10)));
        $paginator = $this->pages->list([
            'search' => isset($arguments['search']) ? trim((string) $arguments['search']) : '',
            'per_page' => $limit,
        ]);

        $rows = collect($paginator->items())->map(fn (CmsPage $page) => [
            'id' => $page->id,
            'title' => $page->title,
            'handle' => $page->handle ?? $page->slug ?? null,
            'status' => $page->status?->value ?? $page->status,
            'published_at' => $page->published_at?->toIso8601String(),
        ])->values()->all();

        return [
            'count' => count($rows),
            'total_matched' => $paginator->total(),
            'pages' => $rows,
        ];
    }
}
