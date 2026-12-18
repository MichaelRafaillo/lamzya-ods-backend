<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\CheckoutProgressRequest;
use App\Http\Requests\Storefront\CheckoutSummaryRequest;
use App\Http\Requests\Storefront\PlaceOrderRequest;
use App\Http\Resources\Storefront\StorefrontOrderResource;
use App\Models\Customer;
use App\Models\Order;
use App\Services\Checkout\AbandonedCheckoutService;
use App\Services\Checkout\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StorefrontCheckoutController extends Controller
{
    public function __construct(
        private readonly CheckoutService $checkoutService,
        private readonly AbandonedCheckoutService $abandonedCheckouts,
    ) {}

    public function progress(CheckoutProgressRequest $request): JsonResponse
    {
        $cart = $this->abandonedCheckouts->saveProgress(
            $this->resolveCustomer($request),
            $this->resolveCartToken($request),
            $request->validated(),
        );

        return response()->json([
            'message' => 'Checkout progress saved.',
            'data' => [
                'id' => $cart->id,
                'token' => $cart->token,
                'email' => $cart->email,
                'phone' => $cart->phone,
                'abandoned_at' => $cart->abandoned_at?->toIso8601String(),
                'recovery_status' => $cart->recovery_status?->value,
                'email_status' => $cart->email_status?->value,
            ],
        ]);
    }

    public function summary(CheckoutSummaryRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $summary = $this->checkoutService->summarize(
            $this->resolveCustomer($request),
            $this->resolveCartToken($request),
            $validated['shipping_address'],
            isset($validated['shipping_rate_id']) ? (int) $validated['shipping_rate_id'] : null,
            $validated['discount_code'] ?? null,
        );

        return response()->json([
            'data' => $summary,
        ]);
    }

    public function placeOrder(PlaceOrderRequest $request): JsonResponse
    {
        $order = $this->checkoutService->placeOrder(
            $this->resolveCustomer($request),
            $this->resolveCartToken($request),
            $request->validated(),
        );

        $orderPayload = (new StorefrontOrderResource($order))->toArray($request);
        $orderPayload['guest_token'] = $order->guest_token;

        return response()->json([
            'message' => 'Order placed successfully.',
            'data' => $orderPayload,
        ], 201);
    }

    public function showOrder(Request $request, int $number): StorefrontOrderResource
    {
        $order = Order::query()
            ->with(['items.variant.product'])
            ->where('number', $number)
            ->first();

        if (! $order) {
            abort(404, 'Order not found.');
        }

        $customer = $this->resolveCustomer($request);
        $guestToken = trim((string) $request->query('token', ''));

        $ownsAsCustomer = $customer !== null && $order->customer_id === $customer->id;
        $matchesGuestToken = $guestToken !== ''
            && filled($order->guest_token)
            && hash_equals((string) $order->guest_token, $guestToken);

        if (! $ownsAsCustomer && ! $matchesGuestToken) {
            abort(403, 'You are not authorized to view this order.');
        }

        return new StorefrontOrderResource($order);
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
}
