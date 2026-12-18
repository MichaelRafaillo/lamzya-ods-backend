<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CmsPage;
use App\Support\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CmsMediaController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', CmsPage::class);

        $validated = $request->validate([
            'image' => ['required', 'image', 'max:5120'],
        ]);

        /** @var \Illuminate\Http\UploadedFile $image */
        $image = $validated['image'];
        $path = MediaStorage::store($image, 'cms/sections');

        return response()->json([
            'message' => 'Image uploaded successfully.',
            'data' => [
                'path' => $path,
                'url' => MediaStorage::url($path),
            ],
        ], 201);
    }
}
