<?php

declare(strict_types=1);

namespace App\Services\Checkout;

use App\Enums\DiscountAppliesTo;
use App\Enums\DiscountClass;
use App\Enums\DiscountCustomerEligibility;
use App\Enums\DiscountMethod;
use App\Enums\DiscountType;
use App\Models\Customer;
use App\Models\Discount;
use App\Services\Customers\CustomerSegmentMembershipService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class DiscountEngine
{
    public function __construct(
        private readonly CustomerSegmentMembershipService $segmentMembership,
    ) {}

    /**
     * @param  list<array{
     *     key: string,
     *     product_id: int|null,
     *     collection_ids: list<int>,
     *     quantity: int,
     *     unit_price: float,
     *     line_subtotal: float
     * }>  $lines
     * @return array{
     *     merchandise_discount: float,
     *     shipping_discount: float,
     *     line_allocations: array<string, float>,
     *     applied: list<array<string, mixed>>,
     *     discounts: list<Discount>,
     *     discount_error: string|null
     * }
     */
    public function resolve(
        array $lines,
        float $merchandiseSubtotal,
        float $shippingFee = 0.0,
        ?string $rawCode = null,
        bool $lockForUpdate = false,
        ?Customer $customer = null,
    ): array {
        $empty = [
            'merchandise_discount' => 0.0,
            'shipping_discount' => 0.0,
            'line_allocations' => [],
            'applied' => [],
            'discounts' => [],
            'discount_error' => null,
        ];

        if ($merchandiseSubtotal <= 0 && $shippingFee <= 0) {
            return $empty;
        }

        $code = $rawCode !== null && trim($rawCode) !== ''
            ? DiscountService::normalizeCode($rawCode)
            : null;

        $discountError = null;
        $codeDiscount = null;

        if ($code !== null) {
            try {
                $codeDiscount = $this->findCodeDiscount($code, $lockForUpdate);
            } catch (ValidationException $e) {
                $discountError = $e->errors()['discount_code'][0] ?? 'Invalid discount code.';
            }
        }

        $automatics = $this->loadAutomaticDiscounts($lockForUpdate);

        $candidates = collect();
        if ($codeDiscount !== null) {
            $candidates->push($codeDiscount);
        }
        $candidates = $candidates->concat($automatics)->unique('id')->values();

        $scored = [];
        foreach ($candidates as $discount) {
            /** @var Discount $discount */
            if (! $discount->isCurrentlyAvailable()) {
                continue;
            }

            if (! $this->customerEligible($discount, $customer)) {
                if ($codeDiscount !== null && $discount->id === $codeDiscount->id) {
                    $discountError = $discountError ?? 'This discount is not available for your account.';
                }
                continue;
            }

            $computed = $this->compute($discount, $lines, $merchandiseSubtotal, $shippingFee);
            if ($computed === null) {
                if ($codeDiscount !== null && $discount->id === $codeDiscount->id) {
                    $discountError = $discountError ?? 'This discount does not apply to the items in your cart.';
                }
                continue;
            }

            $scored[] = [
                'discount' => $discount,
                'bucket' => $discount->class->combinationBucket(),
                'is_code' => $codeDiscount !== null && $discount->id === $codeDiscount->id,
                'merchandise' => $computed['merchandise'],
                'shipping' => $computed['shipping'],
                'line_allocations' => $computed['line_allocations'],
                'savings' => round($computed['merchandise'] + $computed['shipping'], 2),
            ];
        }

        if ($scored === []) {
            return array_merge($empty, ['discount_error' => $discountError]);
        }

        $selected = $this->selectCombinable($scored);

        $merchandise = 0.0;
        $shipping = 0.0;
        $lineAllocations = [];
        $applied = [];
        $discounts = [];

        foreach ($selected as $row) {
            $merchandise += $row['merchandise'];
            $shipping += $row['shipping'];
            foreach ($row['line_allocations'] as $key => $amount) {
                $lineAllocations[$key] = round(($lineAllocations[$key] ?? 0) + $amount, 2);
            }
            $discounts[] = $row['discount'];
            $applied[] = [
                'id' => $row['discount']->id,
                'title' => $row['discount']->displayTitle(),
                'code' => $row['discount']->code,
                'method' => $row['discount']->method->value,
                'class' => $row['discount']->class->value,
                'class_label' => $row['discount']->class->label(),
                'merchandise_amount' => number_format($row['merchandise'], 2, '.', ''),
                'shipping_amount' => number_format($row['shipping'], 2, '.', ''),
                'amount' => number_format($row['savings'], 2, '.', ''),
            ];
        }

        $merchandise = round(min($merchandise, $merchandiseSubtotal), 2);
        $shipping = round(min($shipping, $shippingFee), 2);

        return [
            'merchandise_discount' => $merchandise,
            'shipping_discount' => $shipping,
            'line_allocations' => $lineAllocations,
            'applied' => $applied,
            'discounts' => $discounts,
            'discount_error' => $code !== null && $codeDiscount === null ? $discountError : (
                $code !== null && ! collect($selected)->contains(fn ($row) => $row['is_code'])
                    ? ($discountError ?? 'This discount does not apply to the items in your cart.')
                    : null
            ),
        ];
    }

    private function findCodeDiscount(string $code, bool $lockForUpdate): Discount
    {
        if (str_starts_with($code, '__AUTO__')) {
            throw ValidationException::withMessages([
                'discount_code' => ['Invalid or inactive discount code.'],
            ]);
        }

        $query = Discount::query()
            ->where('method', DiscountMethod::Code->value)
            ->where('code', $code)
            ->with(['collections', 'products', 'customerSegments:id']);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $discount = $query->first();

        if (! $discount || ! $discount->is_active) {
            throw ValidationException::withMessages([
                'discount_code' => ['Invalid or inactive discount code.'],
            ]);
        }

        if (! $discount->isCurrentlyAvailable()) {
            $status = $discount->statusKey();
            $message = match ($status) {
                'scheduled' => 'This discount code is not active yet.',
                'expired' => 'This discount code has expired.',
                default => $discount->usage_limit !== null && $discount->used_count >= $discount->usage_limit
                    ? 'This discount code has reached its usage limit.'
                    : 'Invalid or inactive discount code.',
            };

            throw ValidationException::withMessages([
                'discount_code' => [$message],
            ]);
        }

        return $discount;
    }

    /**
     * @return Collection<int, Discount>
     */
    private function loadAutomaticDiscounts(bool $lockForUpdate): Collection
    {
        $query = Discount::query()
            ->where('method', DiscountMethod::Automatic->value)
            ->where('is_active', true)
            ->with(['collections', 'products', 'customerSegments:id']);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->get()->filter(fn (Discount $discount): bool => $discount->isCurrentlyAvailable())->values();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{merchandise: float, shipping: float, line_allocations: array<string, float>}|null
     */
    private function compute(Discount $discount, array $lines, float $merchandiseSubtotal, float $shippingFee): ?array
    {
        if ($discount->min_subtotal !== null && $merchandiseSubtotal < (float) $discount->min_subtotal) {
            return null;
        }

        return match ($discount->class) {
            DiscountClass::Order => $this->computeOrder($discount, $lines, $merchandiseSubtotal),
            DiscountClass::Product => $this->computeProduct($discount, $lines),
            DiscountClass::Bxgy => $this->computeBxgy($discount, $lines),
            DiscountClass::Shipping => $this->computeShipping($discount, $shippingFee),
        };
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{merchandise: float, shipping: float, line_allocations: array<string, float>}|null
     */
    private function computeOrder(Discount $discount, array $lines, float $merchandiseSubtotal): ?array
    {
        $eligibleLines = $this->eligibleLines($discount, $lines, 'applies');
        if ($eligibleLines === []) {
            return null;
        }

        $eligibleSubtotal = round(array_sum(array_column($eligibleLines, 'line_subtotal')), 2);
        if ($eligibleSubtotal <= 0) {
            return null;
        }

        $amount = $this->amountFor($discount->type, (float) $discount->value, $eligibleSubtotal, $discount->max_discount_amount);
        if ($amount <= 0) {
            return null;
        }

        return [
            'merchandise' => $amount,
            'shipping' => 0.0,
            'line_allocations' => $this->allocateProportionally($eligibleLines, $amount),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{merchandise: float, shipping: float, line_allocations: array<string, float>}|null
     */
    private function computeProduct(Discount $discount, array $lines): ?array
    {
        $eligibleLines = $this->eligibleLines($discount, $lines, 'applies');
        if ($eligibleLines === []) {
            return null;
        }

        $allocations = [];
        $total = 0.0;

        foreach ($eligibleLines as $line) {
            $lineAmount = $this->amountFor(
                $discount->type,
                (float) $discount->value,
                (float) $line['line_subtotal'],
                $discount->max_discount_amount,
            );

            if ($discount->once_per_order && $discount->type === DiscountType::FixedAmount) {
                // Fixed amount off products: apply once across eligible merchandise.
                $eligibleSubtotal = round(array_sum(array_column($eligibleLines, 'line_subtotal')), 2);
                $amount = $this->amountFor($discount->type, (float) $discount->value, $eligibleSubtotal, $discount->max_discount_amount);

                return [
                    'merchandise' => $amount,
                    'shipping' => 0.0,
                    'line_allocations' => $this->allocateProportionally($eligibleLines, $amount),
                ];
            }

            if ($lineAmount <= 0) {
                continue;
            }

            $allocations[$line['key']] = $lineAmount;
            $total += $lineAmount;
        }

        if ($total <= 0) {
            return null;
        }

        return [
            'merchandise' => round($total, 2),
            'shipping' => 0.0,
            'line_allocations' => $allocations,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{merchandise: float, shipping: float, line_allocations: array<string, float>}|null
     */
    private function computeBxgy(Discount $discount, array $lines): ?array
    {
        $buyQty = max(1, (int) ($discount->bxgy_buy_quantity ?? 1));
        $getQty = max(1, (int) ($discount->bxgy_get_quantity ?? 1));
        $getType = $discount->bxgy_get_value_type ?? DiscountType::Percentage;
        $getValue = (float) ($discount->bxgy_get_value ?? 100);

        $buyLines = $this->eligibleLines($discount, $lines, 'buy');
        if ($buyLines === []) {
            $buyLines = $this->eligibleLines($discount, $lines, 'applies');
        }

        $getLines = $this->eligibleLines($discount, $lines, 'get');
        if ($getLines === []) {
            $getLines = $buyLines;
        }

        $buyUnits = $this->expandUnits($buyLines);
        $getUnits = $this->expandUnits($getLines);

        if (count($buyUnits) < $buyQty || $getUnits === []) {
            return null;
        }

        // Prefer discounting cheapest get units.
        usort($getUnits, static fn (array $a, array $b): int => $a['unit_price'] <=> $b['unit_price']);

        $samePool = $buyLines === $getLines
            || (
                count($buyLines) === count($getLines)
                && collect($buyLines)->pluck('key')->sort()->values()->all()
                    === collect($getLines)->pluck('key')->sort()->values()->all()
            );

        if ($samePool) {
            $sets = intdiv(count($buyUnits), $buyQty + $getQty);
            $discountable = $sets * $getQty;
        } else {
            $sets = intdiv(count($buyUnits), $buyQty);
            $discountable = min(count($getUnits), $sets * $getQty);
        }

        if ($discountable <= 0) {
            return null;
        }

        $allocations = [];
        $total = 0.0;
        for ($i = 0; $i < $discountable; $i++) {
            $unit = $getUnits[$i];
            $amount = $this->amountFor($getType, $getValue, (float) $unit['unit_price'], null);
            if ($amount <= 0) {
                continue;
            }
            $key = $unit['key'];
            $allocations[$key] = round(($allocations[$key] ?? 0) + $amount, 2);
            $total += $amount;
        }

        if ($total <= 0) {
            return null;
        }

        return [
            'merchandise' => round($total, 2),
            'shipping' => 0.0,
            'line_allocations' => $allocations,
        ];
    }

    /**
     * @return array{merchandise: float, shipping: float, line_allocations: array<string, float>}|null
     */
    private function computeShipping(Discount $discount, float $shippingFee): ?array
    {
        if ($shippingFee <= 0) {
            return null;
        }

        // Free shipping = 100% of shipping unless a lesser value is configured.
        $type = $discount->type;
        $value = (float) $discount->value;
        if ($value <= 0) {
            $type = DiscountType::Percentage;
            $value = 100;
        }

        $amount = $this->amountFor($type, $value, $shippingFee, $discount->max_discount_amount);
        if ($amount <= 0) {
            return null;
        }

        return [
            'merchandise' => 0.0,
            'shipping' => $amount,
            'line_allocations' => [],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function eligibleLines(Discount $discount, array $lines, string $role): array
    {
        $appliesTo = $discount->applies_to ?? DiscountAppliesTo::All;

        if ($appliesTo === DiscountAppliesTo::All) {
            return array_values($lines);
        }

        $productIds = $discount->products
            ->filter(fn ($product) => ($product->pivot->role ?? 'applies') === $role
                || (($product->pivot->role ?? 'applies') === 'applies' && in_array($role, ['applies', 'buy', 'get'], true)))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $collectionIds = $discount->collections
            ->filter(fn ($collection) => ($collection->pivot->role ?? 'applies') === $role
                || (($collection->pivot->role ?? 'applies') === 'applies' && in_array($role, ['applies', 'buy', 'get'], true)))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Prefer role-specific targets when present.
        $roleProducts = $discount->products
            ->filter(fn ($product) => ($product->pivot->role ?? 'applies') === $role)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $roleCollections = $discount->collections
            ->filter(fn ($collection) => ($collection->pivot->role ?? 'applies') === $role)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($roleProducts !== [] || $roleCollections !== []) {
            $productIds = $roleProducts;
            $collectionIds = $roleCollections;
        }

        return array_values(array_filter($lines, function (array $line) use ($appliesTo, $productIds, $collectionIds): bool {
            $productId = $line['product_id'] !== null ? (int) $line['product_id'] : null;
            $lineCollections = array_map('intval', $line['collection_ids'] ?? []);

            if ($appliesTo === DiscountAppliesTo::SpecificProducts) {
                return $productId !== null && in_array($productId, $productIds, true);
            }

            if ($appliesTo === DiscountAppliesTo::SpecificCollections) {
                return count(array_intersect($lineCollections, $collectionIds)) > 0;
            }

            return true;
        }));
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{key: string, unit_price: float}>
     */
    private function expandUnits(array $lines): array
    {
        $units = [];
        foreach ($lines as $line) {
            $qty = max(0, (int) $line['quantity']);
            for ($i = 0; $i < $qty; $i++) {
                $units[] = [
                    'key' => (string) $line['key'],
                    'unit_price' => (float) $line['unit_price'],
                ];
            }
        }

        return $units;
    }

    private function amountFor(DiscountType $type, float $value, float $base, mixed $cap): float
    {
        if ($base <= 0 || $value <= 0) {
            return 0.0;
        }

        $raw = $type === DiscountType::Percentage
            ? round($base * ($value / 100), 2)
            : round($value, 2);

        if ($cap !== null) {
            $raw = min($raw, (float) $cap);
        }

        return round(max(0.0, min($raw, $base)), 2);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, float>
     */
    private function allocateProportionally(array $lines, float $amount): array
    {
        $subtotal = round(array_sum(array_column($lines, 'line_subtotal')), 2);
        if ($amount <= 0 || $subtotal <= 0) {
            return [];
        }

        $allocations = [];
        $running = 0.0;
        $lastIndex = count($lines) - 1;

        foreach ($lines as $index => $line) {
            $share = $index === $lastIndex
                ? round(max(0.0, $amount - $running), 2)
                : round($amount * ((float) $line['line_subtotal'] / $subtotal), 2);
            $allocations[(string) $line['key']] = $share;
            $running += $share;
        }

        return $allocations;
    }

    /**
     * @param  list<array<string, mixed>>  $scored
     * @return list<array<string, mixed>>
     */
    private function selectCombinable(array $scored): array
    {
        usort($scored, static function (array $a, array $b): int {
            if ($a['is_code'] !== $b['is_code']) {
                return $a['is_code'] ? -1 : 1;
            }

            return $b['savings'] <=> $a['savings'];
        });

        $selected = [];
        $usedBuckets = [];

        foreach ($scored as $candidate) {
            $bucket = $candidate['bucket'];
            if (isset($usedBuckets[$bucket])) {
                continue;
            }

            if ($selected !== [] && ! $this->canCombineWithSelected($candidate, $selected)) {
                continue;
            }

            $selected[] = $candidate;
            $usedBuckets[$bucket] = true;
        }

        return $selected;
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @param  list<array<string, mixed>>  $selected
     */
    private function canCombineWithSelected(array $candidate, array $selected): bool
    {
        /** @var Discount $candidateDiscount */
        $candidateDiscount = $candidate['discount'];
        $candidateBucket = $candidate['bucket'];

        foreach ($selected as $row) {
            /** @var Discount $existing */
            $existing = $row['discount'];
            $existingBucket = $row['bucket'];

            if (! $this->allowsBucket($existing, $candidateBucket) || ! $this->allowsBucket($candidateDiscount, $existingBucket)) {
                return false;
            }
        }

        return true;
    }

    private function allowsBucket(Discount $discount, string $bucket): bool
    {
        return match ($bucket) {
            'product' => (bool) $discount->combines_with_product,
            'order' => (bool) $discount->combines_with_order,
            'shipping' => (bool) $discount->combines_with_shipping,
            default => false,
        };
    }

    private function customerEligible(Discount $discount, ?Customer $customer): bool
    {
        $eligibility = $discount->customer_eligibility ?? DiscountCustomerEligibility::All;

        if ($eligibility === DiscountCustomerEligibility::All) {
            return true;
        }

        if ($customer === null) {
            return false;
        }

        $segmentIds = $discount->relationLoaded('customerSegments')
            ? $discount->customerSegments->pluck('id')->map(fn ($id) => (int) $id)->all()
            : $discount->customerSegments()->pluck('customer_segments.id')->map(fn ($id) => (int) $id)->all();

        if ($segmentIds === []) {
            return false;
        }

        return $this->segmentMembership->customerInAnySegment($customer, $segmentIds);
    }
}
