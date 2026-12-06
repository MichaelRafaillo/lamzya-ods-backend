<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\StoreCmsBannerRequest;
use App\Http\Requests\Cms\UpdateCmsBannerRequest;
use App\Http\Resources\CmsBannerResource;
use App\Models\CmsBanner;
use App\Services\CMS\CmsBannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CmsBannerController extends Controller
{
    public function __construct(
        private readonly CmsBannerService $cmsBannerService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CmsBanner::class);

        $banners = $this->cmsBannerService->list($request->only([
            'search',
            'placement',
            'is_active',
            'per_page',
        ]));

        return CmsBannerResource::collection($banners);
    }

    public function store(StoreCmsBannerRequest $request): JsonResponse
    {
        $data = $request->safe()->except(['image', 'mobile_image']);
        $banner = $this->cmsBannerService->create(
            $data,
            $request->file('image'),
            $request->file('mobile_image'),
        );

        return response()->json([
            'message' => 'CMS banner created successfully.',
            'data' => new CmsBannerResource($banner),
        ], 201);
    }

    public function show(CmsBanner $cmsBanner): CmsBannerResource
    {
        $this->authorize('view', $cmsBanner);

        return new CmsBannerResource($cmsBanner);
    }

    public function update(UpdateCmsBannerRequest $request, CmsBanner $cmsBanner): JsonResponse
    {
        $data = $request->safe()->except(['image', 'mobile_image']);
        $banner = $this->cmsBannerService->update(
            $cmsBanner,
            $data,
            $request->file('image'),
            $request->file('mobile_image'),
        );

        return response()->json([
            'message' => 'CMS banner updated successfully.',
            'data' => new CmsBannerResource($banner),
        ]);
    }

    public function updateViaPost(UpdateCmsBannerRequest $request, CmsBanner $cmsBanner): JsonResponse
    {
        return $this->update($request, $cmsBanner);
    }

    public function destroy(CmsBanner $cmsBanner): JsonResponse
    {
        $this->authorize('delete', $cmsBanner);

        $this->cmsBannerService->delete($cmsBanner);

        return response()->json([
            'message' => 'CMS banner deleted successfully.',
        ]);
    }
}
