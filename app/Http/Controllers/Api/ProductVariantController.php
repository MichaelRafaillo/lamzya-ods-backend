<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductVariantController extends Controller
{
    public function options(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Product::class);

        $search = trim((string) $request->query('search', ''));
        $limit = min(max((int) $request->query('limit', 100), 1), 200);

        $query = ProductVariant::query()
            ->with('product:id,name')
            ->orderBy('sku');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('sku', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('product', fn ($q) => $q->where('name', 'like', "%{$search}%"));
            });
        }

        $variants = $query->limit($limit)->get(['id', 'product_id', 'title', 'sku']);

        return response()->json([
            'data' => $variants->map(fn (ProductVariant $variant) => [
                'id' => $variant->id,
                'title' => $variant->title,
                'sku' => $variant->sku,
                'product_name' => $variant->product?->name,
                'label' => trim(sprintf(
                    '%s — %s (%s)',
                    $variant->product?->name ?? 'Product',
                    $variant->title ?: $variant->sku,
                    $variant->sku,
                )),
            ])->values(),
        ]);
    }
}
