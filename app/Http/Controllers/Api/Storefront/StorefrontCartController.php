<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\AddCartItemRequest;
use App\Http\Requests\Storefront\ApplyCartDiscountRequest;
use App\Http\Requests\Storefront\UpdateCartItemRequest;
use App\Http\Resources\Storefront\StorefrontCartResource;
use App\Models\Cart;
use App\Models\Customer;
use App\Services\Cart\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StorefrontCartController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $cart = $this->cartService->resolveCart(
            $this->resolveCustomer($request),
            $this->resolveCartToken($request),
            createIfMissing: false,
        );

        return $this->cartResponse($cart);
    }

    public function addItem(AddCartItemRequest $request): JsonResponse
    {
        $cart = $this->cartService->addItem(
            $this->resolveCustomer($request),
            $this->resolveCartToken($request),
            (int) $request->validated('variant_id'),
            (int) ($request->validated('quantity') ?? 1),
        );

        return $this->cartResponse($cart, 'Item added to cart.');
    }

    public function updateItem(UpdateCartItemRequest $request, int $variant): JsonResponse
    {
        $cart = $this->cartService->updateItemQuantity(
            $this->resolveCustomer($request),
            $this->resolveCartToken($request),
            $variant,
            (int) $request->validated('quantity'),
        );

        return $this->cartResponse($cart, 'Cart updated.');
    }

    public function removeItem(Request $request, int $variant): JsonResponse
    {
        $cart = $this->cartService->removeItem(
            $this->resolveCustomer($request),
            $this->resolveCartToken($request),
            $variant,
        );

        return $this->cartResponse($cart, 'Item removed from cart.');
    }

    public function applyDiscount(ApplyCartDiscountRequest $request): JsonResponse
    {
        $cart = $this->cartService->applyDiscount(
            $this->resolveCustomer($request),
            $this->resolveCartToken($request),
            (string) $request->validated('code'),
        );

        return $this->cartResponse($cart, 'Discount code applied.');
    }

    public function removeDiscount(Request $request): JsonResponse
    {
        $cart = $this->cartService->removeDiscount(
            $this->resolveCustomer($request),
            $this->resolveCartToken($request),
        );

        return $this->cartResponse($cart, 'Discount code removed.');
    }

    private function resolveCustomer(Request $request): ?Customer
    {
        $user = $request->user('sanctum');

        return $user instanceof Customer ? $user : null;
    }

    private function resolveCartToken(Request $request): ?string
    {
        $header = $request->header('X-Cart-Token');

        return is_string($header) && trim($header) !== '' ? trim($header) : null;
    }

    private function cartResponse(?Cart $cart, ?string $message = null): JsonResponse
    {
        $payload = [
            'data' => (new StorefrontCartResource($cart))->toArray(request()),
        ];

        if ($message !== null) {
            $payload = ['message' => $message] + $payload;
        }

        $response = response()->json($payload);

        if ($cart?->token) {
            $response->headers->set('X-Cart-Token', $cart->token);
        }

        return $response;
    }
}
