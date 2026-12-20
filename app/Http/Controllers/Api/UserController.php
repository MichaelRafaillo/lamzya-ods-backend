<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Admin\UserService;
use App\Services\Rbac\StaffAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function __construct(
        private readonly UserService $userService,
        private readonly StaffAccessService $staffAccessService,
    ) {}

    public function roles(): JsonResponse
    {
        return response()->json([
            'data' => $this->userService->roles(),
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        $users = $this->userService->list($request->only([
            'search',
            'role',
            'is_active',
            'per_page',
        ]));

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->safe()->except(['avatar']);
        $user = $this->userService->create($request->user(), $data, $request->file('avatar'));

        return response()->json([
            'message' => 'User created successfully.',
            'data' => new UserResource($user),
        ], 201);
    }

    public function show(User $user): UserResource
    {
        $this->authorize('view', $user);

        $user->load('roles');

        return new UserResource($user);
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $data = $request->safe()->except(['avatar']);
        $user = $this->userService->update($request->user(), $user, $data, $request->file('avatar'));

        return response()->json([
            'message' => 'User updated successfully.',
            'data' => new UserResource($user),
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        if ($request->user()->is($user)) {
            return response()->json([
                'message' => 'You cannot delete your own account.',
            ], 422);
        }

        $this->userService->delete($request->user(), $user);

        return response()->json([
            'message' => 'User deleted successfully.',
        ]);
    }

    public function effectivePermissions(User $user): JsonResponse
    {
        $this->authorize('view', $user);

        return response()->json([
            'data' => [
                'roles' => $user->getRoleNames()->values()->all(),
                'permissions' => $this->staffAccessService->effectivePermissions($user),
            ],
        ]);
    }
}
