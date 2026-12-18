<?php

declare(strict_types=1);

namespace App\Services\Cart;

use App\Enums\ProductStatus;
use App\Enums\VariantStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\InventoryStock;
use App\Models\ProductVariant;
use App\Services\Checkout\DiscountService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function __construct(
        private readonly DiscountService $discountService,
    ) {}

    public function resolveCart(?Customer $customer, ?string $cartToken, bool $createIfMissing = false): ?Cart
    {
        if ($customer !== null) {
            $cart = Cart::query()->where('customer_id', $customer->id)->first();

            if (! $cart && $createIfMissing) {
                $cart = Cart::query()->create([
                    'token' => Str::random(48),
                    'customer_id' => $customer->id,
                    'expires_at' => now()->addDays(60),
                ]);
            }

            return $cart?->load(['items.variant.product.images', 'items.variant.images']);
        }

        $cleanToken = trim((string) $cartToken);

        if ($cleanToken !== '') {
            $cart = Cart::query()
                ->where('token', $cleanToken)
                ->whereNull('customer_id')
                ->first();

            if ($cart) {
                return $cart->load(['items.variant.product.images', 'items.variant.images']);
            }
        }

        if (! $createIfMissing) {
            return null;
        }

        $cart = Cart::query()->create([
            'token' => Str::random(48),
            'customer_id' => null,
            'expires_at' => now()->addDays(30),
        ]);

        return $cart->load(['items.variant.product.images', 'items.variant.images']);
    }

    public function addItem(?Customer $customer, ?string $cartToken, int $variantId, int $quantity): Cart
    {
        $quantity = max(1, $quantity);

        return DB::transaction(function () use ($customer, $cartToken, $variantId, $quantity): Cart {
            $variant = $this->assertSellableVariant($variantId);
            $available = $this->storefrontAvailableForVariant($variant->id);

            $cart = $this->resolveCart($customer, $cartToken, createIfMissing: true);
            $existing = CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('variant_id', $variant->id)
                ->first();

            $targetQty = ($existing?->quantity ?? 0) + $quantity;

            if ($targetQty > $available) {
                throw ValidationException::withMessages([
                    'quantity' => ["Only {$available} unit(s) currently available in stock."],
                ]);
            }

            if ($existing) {
                $existing->update(['quantity' => $targetQty]);
            } else {
                CartItem::query()->create([
                    'cart_id' => $cart->id,
                    'variant_id' => $variant->id,
                    'quantity' => $targetQty,
                ]);
            }

            $cart->update(['expires_at' => now()->addDays($customer ? 60 : 30)]);

            return $cart->refresh()->load(['items.variant.product.images', 'items.variant.images']);
        });
    }

    public function updateItemQuantity(?Customer $customer, ?string $cartToken, int $variantId, int $quantity): Cart
    {
        return DB::transaction(function () use ($customer, $cartToken, $variantId, $quantity): Cart {
            $cart = $this->resolveCart($customer, $cartToken, createIfMissing: false);

            if (! $cart) {
                throw ValidationException::withMessages([
                    'cart' => ['Cart not found.'],
                ]);
            }

            if ($quantity <= 0) {
                CartItem::query()
                    ->where('cart_id', $cart->id)
                    ->where('variant_id', $variantId)
                    ->delete();

                return $cart->refresh()->load(['items.variant.product.images', 'items.variant.images']);
            }

            $variant = $this->assertSellableVariant($variantId);
            $available = $this->storefrontAvailableForVariant($variant->id);

            if ($quantity > $available) {
                throw ValidationException::withMessages([
                    'quantity' => ["Only {$available} unit(s) currently available in stock."],
                ]);
            }

            $updated = CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('variant_id', $variant->id)
                ->update(['quantity' => $quantity]);

            if (! $updated) {
                CartItem::query()->create([
                    'cart_id' => $cart->id,
                    'variant_id' => $variant->id,
                    'quantity' => $quantity,
                ]);
            }

            return $cart->refresh()->load(['items.variant.product.images', 'items.variant.images']);
        });
    }

    public function removeItem(?Customer $customer, ?string $cartToken, int $variantId): ?Cart
    {
        $cart = $this->resolveCart($customer, $cartToken, createIfMissing: false);

        if (! $cart) {
            return null;
        }

        CartItem::query()
            ->where('cart_id', $cart->id)
            ->where('variant_id', $variantId)
            ->delete();

        return $cart->refresh()->load(['items.variant.product.images', 'items.variant.images']);
    }

    public function applyDiscount(?Customer $customer, ?string $cartToken, string $code): Cart
    {
        $cart = $this->resolveCart($customer, $cartToken, createIfMissing: false);

        if (! $cart || $cart->items->isEmpty()) {
            throw ValidationException::withMessages([
                'discount_code' => ['Add items to your cart before applying a discount code.'],
            ]);
        }

        $resolved = $this->discountService->resolveForCart($cart, 0.0, $code);
        $codeDiscount = collect($resolved['discounts'])->first(
            static fn ($discount) => $discount->code !== null
                && strtoupper((string) $discount->code) === strtoupper(trim($code)),
        );

        if (! $codeDiscount || $resolved['discount_error'] !== null) {
            throw ValidationException::withMessages([
                'discount_code' => [$resolved['discount_error'] ?? 'Invalid or inactive discount code.'],
            ]);
        }

        $cart->update([
            'discount_code' => $codeDiscount->code,
        ]);

        return $cart->refresh()->load(['items.variant.product.images', 'items.variant.images']);
    }

    public function removeDiscount(?Customer $customer, ?string $cartToken): ?Cart
    {
        $cart = $this->resolveCart($customer, $cartToken, createIfMissing: false);

        if (! $cart) {
            return null;
        }

        $cart->update(['discount_code' => null]);

        return $cart->refresh()->load(['items.variant.product.images', 'items.variant.images']);
    }

    public function mergeGuestCartIntoCustomer(?string $guestToken, Customer $customer): ?Cart
    {
        $cleanToken = trim((string) $guestToken);
        if ($cleanToken === '') {
            return $this->resolveCart($customer, null, createIfMissing: false);
        }

        return DB::transaction(function () use ($cleanToken, $customer): ?Cart {
            $guestCart = Cart::query()
                ->where('token', $cleanToken)
                ->whereNull('customer_id')
                ->with('items')
                ->first();

            if (! $guestCart) {
                return $this->resolveCart($customer, null, createIfMissing: false);
            }

            $customerCart = Cart::query()->where('customer_id', $customer->id)->with('items')->first();

            if (! $customerCart) {
                $guestCart->update([
                    'customer_id' => $customer->id,
                    'expires_at' => now()->addDays(60),
                ]);

                return $guestCart->refresh()->load(['items.variant.product.images', 'items.variant.images']);
            }

            foreach ($guestCart->items as $guestItem) {
                $available = $this->storefrontAvailableForVariant($guestItem->variant_id);
                if ($available <= 0) {
                    continue;
                }

                $existing = $customerCart->items->firstWhere('variant_id', $guestItem->variant_id);
                $mergedQty = min($available, ($existing?->quantity ?? 0) + $guestItem->quantity);

                if ($mergedQty <= 0) {
                    continue;
                }

                if ($existing) {
                    $existing->update(['quantity' => $mergedQty]);
                } else {
                    CartItem::query()->create([
                        'cart_id' => $customerCart->id,
                        'variant_id' => $guestItem->variant_id,
                        'quantity' => $mergedQty,
                    ]);
                }
            }

            if (blank($customerCart->discount_code) && filled($guestCart->discount_code)) {
                $customerCart->update(['discount_code' => $guestCart->discount_code]);
            }

            $guestCart->delete();

            return $customerCart->refresh()->load(['items.variant.product.images', 'items.variant.images']);
        });
    }

    public function clear(Cart $cart): void
    {
        $cart->items()->delete();
        $cart->update(['discount_code' => null]);
    }

    /**
     * @return array<string, mixed>
     */
    public function present(?Cart $cart): array
    {
        if (! $cart) {
            return [
                'token' => null,
                'items' => [],
                'items_count' => 0,
                'subtotal' => '0.00',
                'discount_code' => null,
                'discount_amount' => '0.00',
                'shipping_discount' => '0.00',
                'applied_discounts' => [],
                'discount_error' => null,
                'total_before_shipping' => '0.00',
                'all_items_in_stock' => true,
            ];
        }

        $cart->loadMissing(['items.variant.product.images', 'items.variant.images', 'items.variant.product.collections']);

        $variantIds = $cart->items->pluck('variant_id')->unique()->values()->all();
        $availableByVariant = $this->storefrontAvailableMap($variantIds);

        $lines = [];
        $subtotal = 0.0;
        $itemsCount = 0;
        $allInStock = true;

        foreach ($cart->items as $item) {
            $variant = $item->variant;
            $product = $variant?->product;

            $isSellable = $variant !== null
                && $product !== null
                && $variant->status === VariantStatus::Active
                && $product->status === ProductStatus::Active;

            $available = $isSellable ? ($availableByVariant[$item->variant_id] ?? 0) : 0;
            $inStock = $isSellable && $available >= $item->quantity;

            if (! $inStock) {
                $allInStock = false;
            }

            $unitPrice = round((float) ($variant?->selling_price ?? 0), 2);
            $lineTotal = round($unitPrice * $item->quantity, 2);

            $subtotal += $lineTotal;
            $itemsCount += $item->quantity;

            $variantImg = $variant?->images->firstWhere('is_primary', true) ?? $variant?->images->first();
            $productImg = $product?->images->firstWhere('is_primary', true) ?? $product?->images->first();

            $lines[] = [
                'id' => $item->id,
                'variant_id' => $item->variant_id,
                'product_id' => $product?->id,
                'product_slug' => $product?->slug,
                'product_name' => $product?->name,
                'variant_title' => $variant?->title,
                'sku' => $variant?->sku,
                'image_url' => $variantImg?->url ?? $productImg?->url,
                'quantity' => $item->quantity,
                'unit_price' => number_format($unitPrice, 2, '.', ''),
                'compare_at_price' => $variant?->compare_at_price !== null
                    ? number_format((float) $variant->compare_at_price, 2, '.', '')
                    : null,
                'line_total' => number_format($lineTotal, 2, '.', ''),
                'available_quantity' => $available,
                'in_stock' => $inStock,
            ];
        }

        $subtotal = round($subtotal, 2);
        $resolved = $subtotal > 0 || filled($cart->discount_code)
            ? $this->discountService->resolveForCart($cart)
            : [
                'merchandise_discount' => 0.0,
                'shipping_discount' => 0.0,
                'applied' => [],
                'discount_error' => null,
            ];

        $discountAmount = (float) $resolved['merchandise_discount'];
        $discountError = $resolved['discount_error'];
        $totalBeforeShipping = round(max(0.0, $subtotal - $discountAmount), 2);

        return [
            'token' => $cart->token,
            'items' => $lines,
            'items_count' => $itemsCount,
            'subtotal' => number_format($subtotal, 2, '.', ''),
            'discount_code' => $cart->discount_code,
            'discount_amount' => number_format($discountAmount, 2, '.', ''),
            'shipping_discount' => number_format((float) $resolved['shipping_discount'], 2, '.', ''),
            'applied_discounts' => $resolved['applied'],
            'discount_error' => $discountError,
            'total_before_shipping' => number_format($totalBeforeShipping, 2, '.', ''),
            'all_items_in_stock' => $allInStock,
        ];
    }

    public function storefrontAvailableForVariant(int $variantId): int
    {
        return $this->storefrontAvailableMap([$variantId])[$variantId] ?? 0;
    }

    /**
     * @param  list<int>  $variantIds
     * @return array<int, int>
     */
    public function storefrontAvailableMap(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        $sums = InventoryStock::query()
            ->selectRaw('inventory_stock.variant_id, COALESCE(SUM(inventory_stock.available_quantity), 0) as total_available')
            ->join('inventories', 'inventories.id', '=', 'inventory_stock.inventory_id')
            ->whereIn('inventory_stock.variant_id', $variantIds)
            ->where('inventories.is_active', true)
            ->where('inventories.is_storefront', true)
            ->groupBy('inventory_stock.variant_id')
            ->pluck('total_available', 'variant_id');

        $map = [];
        foreach ($variantIds as $id) {
            $map[(int) $id] = max(0, (int) ($sums[$id] ?? 0));
        }

        return $map;
    }

    private function assertSellableVariant(int $variantId): ProductVariant
    {
        $variant = ProductVariant::query()
            ->with('product')
            ->find($variantId);

        if (
            ! $variant
            || $variant->status !== VariantStatus::Active
            || ! $variant->product
            || $variant->product->status !== ProductStatus::Active
        ) {
            throw ValidationException::withMessages([
                'variant_id' => ['Selected product variant is not available for purchase.'],
            ]);
        }

        return $variant;
    }
}
