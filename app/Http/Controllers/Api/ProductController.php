<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\Catalog\ProductService;
use App\Services\Inventory\InventoryStockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $productService,
        private readonly InventoryStockService $inventoryStockService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Product::class);

        $products = $this->productService->list($request->only([
            'search',
            'collection_id',
            'status',
            'per_page',
        ]));

        return ProductResource::collection($products);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $images = $request->file('images', []);
        if (! is_array($images)) {
            $images = array_filter([$images]);
        }

        $product = $this->productService->create($validated, $images);

        return response()->json([
            'message' => 'Product created successfully.',
            'data' => new ProductResource($product),
        ], 201);
    }

    public function show(Product $product): ProductResource
    {
        $this->authorize('view', $product);

        return new ProductResource($this->productService->loadFull($product));
    }

    public function stockSummary(Product $product): JsonResponse
    {
        $this->authorize('view', $product);

        return response()->json([
            'data' => $this->inventoryStockService->stockSummaryForProduct($product->id),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $validated = $request->validated();
        $images = $request->file('images', []);
        if (! is_array($images)) {
            $images = array_filter([$images]);
        }

        $product = $this->productService->update($product, $validated, $images);

        return response()->json([
            'message' => 'Product updated successfully.',
            'data' => new ProductResource($product),
        ]);
    }

    public function updateViaPost(UpdateProductRequest $request, Product $product): JsonResponse
    {
        return $this->update($request, $product);
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->authorize('delete', $product);

        $this->productService->delete($product);

        return response()->json([
            'message' => 'Product deleted successfully.',
        ]);
    }
}
