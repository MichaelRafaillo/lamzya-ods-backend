<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Collection\StoreCollectionRequest;
use App\Http\Requests\Collection\UpdateCollectionRequest;
use App\Http\Resources\CollectionResource;
use App\Models\Collection;
use App\Services\Catalog\CollectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CollectionController extends Controller
{
    public function __construct(
        private readonly CollectionService $collectionService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Collection::class);

        $collections = $this->collectionService->list($request->only([
            'search',
            'status',
            'type',
            'per_page',
        ]));

        return CollectionResource::collection($collections);
    }

    public function options(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Collection::class);

        return response()->json([
            'data' => $this->collectionService->options(),
        ]);
    }

    public function previewCount(Request $request): JsonResponse
    {
        $this->authorize('create', Collection::class);

        $validated = $request->validate([
            'match' => ['sometimes', 'in:all,any'],
            'rules' => ['required', 'array'],
            'rules.*.column' => ['required', 'string'],
            'rules.*.operator' => ['required', 'string'],
            'rules.*.value' => ['required', 'string'],
        ]);

        return response()->json([
            'data' => [
                'count' => $this->collectionService->previewCount($validated),
            ],
        ]);
    }

    public function store(StoreCollectionRequest $request): JsonResponse
    {
        $data = $request->safe()->except(['image']);
        $collection = $this->collectionService->create($data, $request->file('image'));

        return response()->json([
            'message' => 'Collection created successfully.',
            'data' => new CollectionResource($collection),
        ], 201);
    }

    public function show(Collection $collection): CollectionResource
    {
        $this->authorize('view', $collection);

        return new CollectionResource($this->collectionService->loadFull($collection));
    }

    public function update(UpdateCollectionRequest $request, Collection $collection): JsonResponse
    {
        $data = $request->safe()->except(['image']);
        $collection = $this->collectionService->update($collection, $data, $request->file('image'));

        return response()->json([
            'message' => 'Collection updated successfully.',
            'data' => new CollectionResource($collection),
        ]);
    }

    public function updateViaPost(UpdateCollectionRequest $request, Collection $collection): JsonResponse
    {
        return $this->update($request, $collection);
    }

    public function destroy(Collection $collection): JsonResponse
    {
        $this->authorize('delete', $collection);

        $this->collectionService->delete($collection);

        return response()->json([
            'message' => 'Collection deleted successfully.',
        ]);
    }
}
