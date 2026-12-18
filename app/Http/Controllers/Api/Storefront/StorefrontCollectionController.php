<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Catalog\StorefrontCatalogService;
use Illuminate\Http\JsonResponse;

class StorefrontCollectionController extends Controller
{
    public function __construct(
        private readonly StorefrontCatalogService $catalogService,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->catalogService->collections(),
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $collection = $this->catalogService->collectionBySlug($slug);

        if ($collection === null) {
            abort(404, 'Collection not found.');
        }

        return response()->json([
            'data' => $collection,
        ]);
    }
}
