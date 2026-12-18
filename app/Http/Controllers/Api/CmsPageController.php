<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\StoreCmsPageRequest;
use App\Http\Requests\Cms\UpdateCmsPageRequest;
use App\Http\Resources\CmsPageResource;
use App\Models\CmsPage;
use App\Services\CMS\CmsPageService;
use App\Services\CMS\CmsSectionSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CmsPageController extends Controller
{
    public function __construct(
        private readonly CmsPageService $cmsPageService,
    ) {}

    public function sectionTypes(): JsonResponse
    {
        $this->authorize('viewAny', CmsPage::class);

        return response()->json([
            'data' => CmsSectionSchema::definitions(),
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CmsPage::class);

        $pages = $this->cmsPageService->list($request->only([
            'search',
            'status',
            'per_page',
        ]));

        return CmsPageResource::collection($pages);
    }

    public function store(StoreCmsPageRequest $request): JsonResponse
    {
        $page = $this->cmsPageService->create($request->cmsPagePayload());

        return response()->json([
            'message' => 'CMS page created successfully.',
            'data' => new CmsPageResource($page),
        ], 201);
    }

    public function show(CmsPage $cmsPage): CmsPageResource
    {
        $this->authorize('view', $cmsPage);

        return new CmsPageResource($cmsPage);
    }

    public function update(UpdateCmsPageRequest $request, CmsPage $cmsPage): JsonResponse
    {
        $page = $this->cmsPageService->update($cmsPage, $request->cmsPagePayload());

        return response()->json([
            'message' => 'CMS page updated successfully.',
            'data' => new CmsPageResource($page),
        ]);
    }

    public function destroy(CmsPage $cmsPage): JsonResponse
    {
        $this->authorize('delete', $cmsPage);

        $this->cmsPageService->delete($cmsPage);

        return response()->json([
            'message' => 'CMS page deleted successfully.',
        ]);
    }
}
