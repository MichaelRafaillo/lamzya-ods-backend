<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\StorefrontLoginRequest;
use App\Http\Requests\Storefront\StorefrontRegisterRequest;
use App\Http\Resources\Storefront\StorefrontCustomerResource;
use App\Models\Customer;
use App\Services\Cart\CartService;
use App\Services\Customers\StorefrontCustomerAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StorefrontAuthController extends Controller
{
    public function __construct(
        private readonly StorefrontCustomerAuthService $authService,
        private readonly CartService $cartService,
    ) {}

    public function register(StorefrontRegisterRequest $request): JsonResponse
    {
        $guestCartToken = $request->header('X-Cart-Token');
        $result = $this->authService->register($request->validated(), $guestCartToken);

        return response()->json([
            'message' => 'Account created successfully.',
            'data' => [
                'customer' => new StorefrontCustomerResource($result['customer']),
                'token' => $result['token'],
                'token_type' => 'Bearer',
                'cart' => $this->cartService->present($result['cart']),
            ],
        ], 201);
    }

    public function login(StorefrontLoginRequest $request): JsonResponse
    {
        $guestCartToken = $request->header('X-Cart-Token');
        $result = $this->authService->login(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->input('device_name'),
            $guestCartToken,
        );

        return response()->json([
            'message' => 'Login successful.',
            'data' => [
                'customer' => new StorefrontCustomerResource($result['customer']),
                'token' => $result['token'],
                'token_type' => 'Bearer',
                'cart' => $this->cartService->present($result['cart']),
            ],
        ]);
    }

    public function me(Request $request): StorefrontCustomerResource
    {
        /** @var Customer $customer */
        $customer = $request->user();

        return new StorefrontCustomerResource($customer->load(['defaultAddress', 'addresses']));
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user();
        $this->authService->logout($customer);

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }
}
