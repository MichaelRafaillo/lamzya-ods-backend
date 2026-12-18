<?php

declare(strict_types=1);

namespace App\Services\Checkout;

use App\Enums\CheckoutEmailStatus;
use App\Enums\CheckoutRecoveryStatus;
use App\Jobs\SendAbandonedCheckoutRecoveryJob;
use App\Models\Cart;
use App\Models\Customer;
use App\Models\Order;
use App\Services\Cart\CartService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AbandonedCheckoutService
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly ShippingRateService $shippingRates,
        private readonly DiscountService $discountService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveProgress(?Customer $customer, ?string $cartToken, array $data): Cart
    {
        $cart = $this->cartService->resolveCart($customer, $cartToken, createIfMissing: false);

        if (! $cart) {
            throw ValidationException::withMessages([
                'cart' => ['Cart not found.'],
            ]);
        }

        if ($cart->items->isEmpty()) {
            throw ValidationException::withMessages([
                'cart' => ['Your cart is empty.'],
            ]);
        }

        $email = array_key_exists('email', $data)
            ? $this->nullableTrim($data['email'] ?? null)
            : $cart->email;
        $phone = array_key_exists('phone', $data)
            ? $this->nullableTrim($data['phone'] ?? null)
            : $cart->phone;

        if (! filled($email) && ! filled($phone)) {
            throw ValidationException::withMessages([
                'email' => ['Enter an email or phone number to save checkout progress.'],
            ]);
        }

        $shippingAddress = array_key_exists('shipping_address', $data)
            ? $this->normalizeShippingAddress(is_array($data['shipping_address'] ?? null) ? $data['shipping_address'] : [])
            : ($cart->shipping_address ?? null);

        $firstName = array_key_exists('first_name', $data)
            ? $this->nullableTrim($data['first_name'] ?? null)
            : $cart->first_name;
        $lastName = array_key_exists('last_name', $data)
            ? $this->nullableTrim($data['last_name'] ?? null)
            : $cart->last_name;

        if (is_array($shippingAddress)) {
            if ($firstName === null && filled($shippingAddress['first_name'] ?? null)) {
                $firstName = $this->nullableTrim($shippingAddress['first_name']);
            }
            if ($lastName === null && filled($shippingAddress['last_name'] ?? null)) {
                $lastName = $this->nullableTrim($shippingAddress['last_name']);
            }
            if ($phone === null && filled($shippingAddress['phone'] ?? null)) {
                $phone = $this->nullableTrim($shippingAddress['phone']);
            }
        }

        $shippingRateId = array_key_exists('shipping_rate_id', $data)
            ? (isset($data['shipping_rate_id']) ? (int) $data['shipping_rate_id'] : null)
            : $cart->shipping_rate_id;

        $customerNote = array_key_exists('customer_note', $data)
            ? $this->nullableTrim($data['customer_note'] ?? null)
            : $cart->customer_note;

        $updates = [
            'email' => $email,
            'phone' => $phone,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'shipping_address' => $shippingAddress,
            'shipping_rate_id' => $shippingRateId,
            'customer_note' => $customerNote,
        ];

        if ($cart->abandoned_at === null) {
            $updates['abandoned_at'] = now();
        }

        if ($cart->recovery_status === CheckoutRecoveryStatus::Recovered) {
            $updates['recovery_status'] = CheckoutRecoveryStatus::NotRecovered;
            $updates['completed_order_id'] = null;
        }

        $cart->update($updates);

        return $cart->refresh()->load(['items.variant.product.images', 'items.variant.images', 'customer', 'shippingRate']);
    }

    public function markRecovered(Cart $cart, Order $order): void
    {
        $cart->update([
            'recovery_status' => CheckoutRecoveryStatus::Recovered,
            'completed_order_id' => $order->id,
        ]);
    }

    /**
     * @param  array{search?: string, email_status?: string, recovery_status?: string, per_page?: int, page?: int}  $filters
     * @return LengthAwarePaginator<int, Cart>
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = Cart::query()
            ->with(['customer', 'shippingRate', 'items.variant.product.images', 'items.variant.images'])
            ->withCount('items');

        $recoveryStatus = $filters['recovery_status'] ?? CheckoutRecoveryStatus::NotRecovered->value;

        if ($recoveryStatus === CheckoutRecoveryStatus::NotRecovered->value || $recoveryStatus === 'incomplete') {
            $query->abandonedIncomplete();
        } elseif ($recoveryStatus === 'all') {
            $query->where(function ($inner): void {
                $inner->whereNotNull('email')->where('email', '!=', '')
                    ->orWhere(function ($phone): void {
                        $phone->whereNotNull('phone')->where('phone', '!=', '');
                    });
            });
        } else {
            $query->where('recovery_status', $recoveryStatus)
                ->where(function ($inner): void {
                    $inner->whereNotNull('email')->where('email', '!=', '')
                        ->orWhere(function ($phone): void {
                            $phone->whereNotNull('phone')->where('phone', '!=', '');
                        });
                });
        }

        if (! empty($filters['email_status'])) {
            $query->where('email_status', $filters['email_status']);
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($inner) use ($search): void {
                $inner->where('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('id', $search)
                    ->orWhere('token', 'like', "%{$search}%");
            });
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);

        return $query
            ->orderByDesc(DB::raw('COALESCE(abandoned_at, updated_at)'))
            ->paginate($perPage);
    }

    public function findForAdmin(int $cartId): Cart
    {
        $cart = Cart::query()
            ->with([
                'customer',
                'shippingRate',
                'completedOrder',
                'items.variant.product.images',
                'items.variant.images',
            ])
            ->find($cartId);

        if (! $cart || (! filled($cart->email) && ! filled($cart->phone))) {
            abort(404, 'Abandoned checkout not found.');
        }

        return $cart;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentDetail(Cart $cart): array
    {
        $presented = $this->cartService->present($cart);
        $shippingAddress = is_array($cart->shipping_address) ? $cart->shipping_address : [];
        $subtotal = round((float) $presented['subtotal'], 2);

        $shippingFee = 0.0;
        $shippingDiscount = 0.0;
        $shippingLabel = null;
        $selectedRate = null;

        if ($cart->shipping_rate_id && ! empty($shippingAddress)) {
            $territory = (string) ($shippingAddress['territory_code'] ?? 'EG');
            $zone = isset($shippingAddress['zone_code']) ? (string) $shippingAddress['zone_code'] : null;
            $eligible = $this->shippingRates->eligibleForAddress($territory, $zone, $subtotal);

            foreach ($eligible as $entry) {
                if ($entry['rate']->id === (int) $cart->shipping_rate_id) {
                    $selectedRate = $entry['rate'];
                    $shippingFee = (float) $entry['effective_price'];
                    $shippingLabel = $entry['rate']->name;
                    break;
                }
            }

            if ($selectedRate) {
                $resolved = $this->discountService->resolveForCart($cart, $shippingFee, $cart->discount_code);
                $shippingDiscount = (float) ($resolved['shipping_discount'] ?? 0);
                $presented['discount_amount'] = number_format((float) ($resolved['merchandise_discount'] ?? $presented['discount_amount']), 2, '.', '');
                $presented['shipping_discount'] = number_format($shippingDiscount, 2, '.', '');
                $presented['applied_discounts'] = $resolved['applied'] ?? $presented['applied_discounts'];
            }
        }

        $payableShipping = round(max(0.0, $shippingFee - $shippingDiscount), 2);
        $discountAmount = round((float) $presented['discount_amount'], 2);
        $total = round(max(0.0, $subtotal - $discountAmount) + $payableShipping, 2);

        return [
            'cart' => $cart,
            'presented' => $presented,
            'totals' => [
                'subtotal' => number_format($subtotal, 2, '.', ''),
                'discount_amount' => number_format($discountAmount, 2, '.', ''),
                'shipping' => number_format($payableShipping, 2, '.', ''),
                'shipping_discount' => number_format($shippingDiscount, 2, '.', ''),
                'tax' => '0.00',
                'total' => number_format($total, 2, '.', ''),
                'items_count' => (int) $presented['items_count'],
                'shipping_label' => $shippingLabel,
            ],
        ];
    }

    public function updateAdminNote(Cart $cart, ?string $note): Cart
    {
        $cart->update([
            'admin_note' => $this->nullableTrim($note),
        ]);

        return $cart->refresh();
    }

    public function sendRecovery(Cart $cart): void
    {
        if (! config('lamzya.abandoned_checkout.recovery_mail_enabled')) {
            throw ValidationException::withMessages([
                'email' => ['Recovery email is not configured. Set ABANDONED_CHECKOUT_RECOVERY_MAIL=true after mail is ready.'],
            ]);
        }

        if (! filled($cart->email)) {
            throw ValidationException::withMessages([
                'email' => ['This checkout has no email address.'],
            ]);
        }

        if ($cart->recovery_status === CheckoutRecoveryStatus::Recovered) {
            throw ValidationException::withMessages([
                'recovery_status' => ['This checkout has already been recovered.'],
            ]);
        }

        SendAbandonedCheckoutRecoveryJob::dispatch($cart->id);
    }

    /**
     * @param  array<string, mixed>  $address
     * @return array<string, mixed>|null
     */
    private function normalizeShippingAddress(array $address): ?array
    {
        if ($address === []) {
            return null;
        }

        $normalized = [
            'first_name' => $this->nullableTrim($address['first_name'] ?? null),
            'last_name' => $this->nullableTrim($address['last_name'] ?? null),
            'phone' => $this->nullableTrim($address['phone'] ?? null),
            'address1' => $this->nullableTrim($address['address1'] ?? null),
            'address2' => $this->nullableTrim($address['address2'] ?? null),
            'city' => $this->nullableTrim($address['city'] ?? null),
            'zone_code' => $this->nullableTrim($address['zone_code'] ?? null),
            'territory_code' => $this->nullableTrim($address['territory_code'] ?? null) ?? 'EG',
            'postal_code' => $this->nullableTrim($address['postal_code'] ?? null),
            'country' => $this->nullableTrim($address['country'] ?? null) ?? 'Egypt',
        ];

        $hasAny = collect($normalized)->except(['territory_code', 'country'])->contains(fn ($v) => filled($v));

        return $hasAny ? $normalized : null;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
