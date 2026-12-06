<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\ListStorefrontProductsRequest;
use App\Services\Catalog\StorefrontCatalogService;
use Illuminate\Http\JsonResponse;

class StorefrontCatalogController extends Controller
{
    public function __construct(
        private readonly StorefrontCatalogService $catalogService,
    ) {}

    public function index(ListStorefrontProductsRequest $request): JsonResponse
    {
        return response()->json(
            $this->catalogService->products($request->validated()),
        );
    }

    public function slugs(): JsonResponse
    {
        return response()->json([
            'data' => $this->catalogService->slugManifest(),
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $product = $this->catalogService->productBySlug($slug);

        if ($product === null) {
            abort(404, 'Product not found.');
        }

        return response()->json([
            'data' => $product,
        ]);
    }
}
