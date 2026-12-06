<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\StorefrontAddressRequest;
use App\Http\Resources\Storefront\StorefrontCustomerAddressResource;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Services\Customers\StorefrontCustomerAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StorefrontAddressController extends Controller
{
    public function __construct(
        private readonly StorefrontCustomerAccountService $accountService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var Customer $customer */
        $customer = $request->user();

        return StorefrontCustomerAddressResource::collection(
            $this->accountService->listAddresses($customer),
        );
    }

    public function store(StorefrontAddressRequest $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user();
        $address = $this->accountService->createAddress($customer, $request->validated());

        return response()->json([
            'message' => 'Address added successfully.',
            'data' => new StorefrontCustomerAddressResource($address),
        ], 201);
    }

    public function show(Request $request, CustomerAddress $address): StorefrontCustomerAddressResource
    {
        $this->assertOwnership($request, $address);

        return new StorefrontCustomerAddressResource($address);
    }

    public function update(StorefrontAddressRequest $request, CustomerAddress $address): JsonResponse
    {
        $customer = $this->assertOwnership($request, $address);
        $updated = $this->accountService->updateAddress($customer, $address, $request->validated());

        return response()->json([
            'message' => 'Address updated successfully.',
            'data' => new StorefrontCustomerAddressResource($updated),
        ]);
    }

    public function destroy(Request $request, CustomerAddress $address): JsonResponse
    {
        $customer = $this->assertOwnership($request, $address);
        $this->accountService->deleteAddress($customer, $address);

        return response()->json([
            'message' => 'Address deleted successfully.',
        ]);
    }

    private function assertOwnership(Request $request, CustomerAddress $address): Customer
    {
        /** @var Customer $customer */
        $customer = $request->user();

        if ($address->customer_id !== $customer->id) {
            abort(404, 'Address not found.');
        }

        return $customer;
    }
}
