<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Services\CMS\StorefrontCmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StorefrontCmsController extends Controller
{
    public function __construct(
        private readonly StorefrontCmsService $cmsService,
    ) {}

    public function showPage(string $slug): JsonResponse
    {
        $page = $this->cmsService->pageBySlug($slug);

        if ($page === null) {
            abort(404, 'Page not found.');
        }

        return response()->json([
            'data' => $page,
        ]);
    }

    public function banners(Request $request): JsonResponse
    {
        $placement = $request->query('placement');

        return response()->json([
            'data' => $this->cmsService->banners(is_string($placement) ? $placement : null),
        ]);
    }
}
