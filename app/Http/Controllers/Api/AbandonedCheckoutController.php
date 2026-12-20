<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AbandonedCheckout\UpdateAbandonedCheckoutNoteRequest;
use App\Http\Resources\AbandonedCheckoutResource;
use App\Services\Checkout\AbandonedCheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AbandonedCheckoutController extends Controller
{
    public function __construct(
        private readonly AbandonedCheckoutService $abandonedCheckouts,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeAbility('abandoned_checkouts.view');

        $checkouts = $this->abandonedCheckouts->list($request->only([
            'search',
            'email_status',
            'recovery_status',
            'per_page',
            'page',
        ]));

        return AbandonedCheckoutResource::collection($checkouts);
    }

    public function show(int $abandoned_checkout): AbandonedCheckoutResource
    {
        $this->authorizeAbility('abandoned_checkouts.view');

        $cart = $this->abandonedCheckouts->findForAdmin($abandoned_checkout);

        return new AbandonedCheckoutResource($cart, true);
    }

    public function updateNote(UpdateAbandonedCheckoutNoteRequest $request, int $abandoned_checkout): JsonResponse
    {
        $cart = $this->abandonedCheckouts->findForAdmin($abandoned_checkout);
        $updated = $this->abandonedCheckouts->updateAdminNote(
            $cart,
            $request->validated('admin_note'),
        );

        return response()->json([
            'message' => 'Note saved.',
            'data' => (new AbandonedCheckoutResource($updated, true))->resolve(),
        ]);
    }

    public function sendRecovery(Request $request, int $abandoned_checkout): JsonResponse
    {
        $this->authorizeAbility('abandoned_checkouts.manage');

        $cart = $this->abandonedCheckouts->findForAdmin($abandoned_checkout);
        $this->abandonedCheckouts->sendRecovery($cart);

        return response()->json([
            'message' => 'Recovery email queued.',
            'data' => (new AbandonedCheckoutResource($cart->fresh([
                'customer',
                'shippingRate',
                'items.variant.product.images',
                'items.variant.images',
            ]), true))->resolve(),
        ]);
    }

    private function authorizeAbility(string $permission): void
    {
        abort_unless(request()->user()?->can($permission) === true, 403);
    }
}
