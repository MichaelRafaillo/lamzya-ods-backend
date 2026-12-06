<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\UpdateStorefrontProfileRequest;
use App\Http\Resources\Storefront\StorefrontCustomerResource;
use App\Http\Resources\Storefront\StorefrontOrderResource;
use App\Models\Customer;
use App\Services\Customers\StorefrontCustomerAccountService;
use App\Services\Customers\StorefrontCustomerAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StorefrontAccountController extends Controller
{
    public function __construct(
        private readonly StorefrontCustomerAuthService $authService,
        private readonly StorefrontCustomerAccountService $accountService,
    ) {}

    public function updateProfile(UpdateStorefrontProfileRequest $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user();
        $updated = $this->authService->updateProfile($customer, $request->validated());

        return response()->json([
            'message' => 'Profile updated successfully.',
            'data' => new StorefrontCustomerResource($updated),
        ]);
    }

    public function orders(Request $request): AnonymousResourceCollection
    {
        /** @var Customer $customer */
        $customer = $request->user();
        $perPage = (int) $request->query('per_page', 15);

        return StorefrontOrderResource::collection(
            $this->accountService->listOrders($customer, $perPage),
        );
    }

    public function showOrder(Request $request, int $number): StorefrontOrderResource
    {
        /** @var Customer $customer */
        $customer = $request->user();
        $order = $this->accountService->findOrderByNumber($customer, $number);

        if (! $order) {
            abort(404, 'Order not found.');
        }

        return new StorefrontOrderResource($order);
    }
}
