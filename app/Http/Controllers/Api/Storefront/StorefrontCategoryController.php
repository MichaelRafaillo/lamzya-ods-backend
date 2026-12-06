<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Catalog\StorefrontCatalogService;
use Illuminate\Http\JsonResponse;

class StorefrontCategoryController extends Controller
{
    public function __construct(
        private readonly StorefrontCatalogService $catalogService,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->catalogService->categories(),
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $category = $this->catalogService->categoryBySlug($slug);

        if ($category === null) {
            abort(404, 'Category not found.');
        }

        return response()->json([
            'data' => $category,
        ]);
    }
}
