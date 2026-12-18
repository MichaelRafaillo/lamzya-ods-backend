<?php

declare(strict_types=1);

namespace App\Services\Checkout;

use App\Enums\DiscountAppliesTo;
use App\Enums\DiscountClass;
use App\Enums\DiscountMethod;
use App\Enums\DiscountType;
use App\Models\Cart;
use App\Models\Discount;
use App\Models\Product;
use App\Services\Admin\AppLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DiscountService
{
    public function __construct(
        private readonly AppLogService $appLogs,
        private readonly DiscountEngine $engine,
    ) {}

    /**
     * @param  array{search?: string, is_active?: bool|string, type?: string, method?: string, class?: string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = Discount::query()
            ->with(['collections', 'products', 'customerSegments'])
            ->latest('id');

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($inner) use ($search): void {
                $inner->where('code', 'like', '%'.strtoupper($search).'%')
                    ->orWhere('title', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['method'])) {
            $query->where('method', $filters['method']);
        }

        if (! empty($filters['class'])) {
            $query->where('class', $filters['class']);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = (int) ($filters['per_page'] ?? 15);

        return $query->paginate(max(1, min($perPage, 100)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Discount
    {
        return DB::transaction(function () use ($data): Discount {
            $targets = $this->extractTargets($data);
            $payload = $this->normalizePayload($data);

            $discount = Discount::query()->create($payload);
            if ($targets !== null) {
                $this->syncTargets($discount, $targets);
            }
            $this->syncCustomerSegments($discount, $data);
            $this->appLogs->info($discount, 'Discount created', $discount->displayTitle());

            return $discount->load(['collections', 'products', 'customerSegments']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Discount $discount, array $data): Discount
    {
        return DB::transaction(function () use ($discount, $data): Discount {
            $targets = $this->extractTargets($data);
            $payload = $this->normalizePayload($data, partial: true);

            if ($payload !== []) {
                $discount->update($payload);
            }

            if ($targets !== null) {
                $this->syncTargets($discount, $targets);
            }

            if (array_key_exists('customer_segment_ids', $data) || array_key_exists('customer_eligibility', $data)) {
                $this->syncCustomerSegments($discount, $data);
            }

            $refreshed = $discount->refresh()->load(['collections', 'products', 'customerSegments']);
            $this->appLogs->info($refreshed, 'Discount updated', $refreshed->displayTitle());

            return $refreshed;
        });
    }

    public function delete(Discount $discount): void
    {
        DB::transaction(function () use ($discount): void {
            $this->appLogs->info($discount, 'Discount deleted', $discount->displayTitle());
            $discount->delete();
        });
    }

    /**
     * Legacy helper used by older call sites — evaluates a code against merchandise subtotal only.
     *
     * @return array{discount: Discount, amount: float}
     */
    public function evaluate(string $rawCode, float $subtotal, bool $lockForUpdate = false): array
    {
        $result = $this->engine->resolve(
            lines: [[
                'key' => 'cart',
                'product_id' => null,
                'collection_ids' => [],
                'quantity' => 1,
                'unit_price' => $subtotal,
                'line_subtotal' => $subtotal,
            ]],
            merchandiseSubtotal: $subtotal,
            shippingFee: 0.0,
            rawCode: $rawCode,
            lockForUpdate: $lockForUpdate,
        );

        if ($result['discount_error'] !== null || $result['discounts'] === []) {
            throw ValidationException::withMessages([
                'discount_code' => [$result['discount_error'] ?? 'Invalid or inactive discount code.'],
            ]);
        }

        $discount = $result['discounts'][0];

        return [
            'discount' => $discount,
            'amount' => $result['merchandise_discount'],
        ];
    }

    /**
     * @return array{
     *     merchandise_discount: float,
     *     shipping_discount: float,
     *     line_allocations: array<string, float>,
     *     applied: list<array<string, mixed>>,
     *     discounts: list<Discount>,
     *     discount_error: string|null
     * }
     */
    public function resolveForCart(
        Cart $cart,
        float $shippingFee = 0.0,
        ?string $rawCode = null,
        bool $lockForUpdate = false,
        ?\App\Models\Customer $customer = null,
    ): array {
        $cart->loadMissing(['items.variant.product.collections', 'customer']);

        $lines = [];
        $subtotal = 0.0;

        foreach ($cart->items as $item) {
            $variant = $item->variant;
            $product = $variant?->product;
            $unitPrice = round((float) ($variant?->selling_price ?? 0), 2);
            $lineSubtotal = round($unitPrice * $item->quantity, 2);
            $subtotal += $lineSubtotal;

            $collectionIds = $product
                ? $product->collections->pluck('id')->map(fn ($id) => (int) $id)->all()
                : [];

            $lines[] = [
                'key' => (string) $item->id,
                'product_id' => $product?->id,
                'collection_ids' => $collectionIds,
                'quantity' => (int) $item->quantity,
                'unit_price' => $unitPrice,
                'line_subtotal' => $lineSubtotal,
            ];
        }

        $code = $rawCode ?? $cart->discount_code;

        return $this->engine->resolve(
            lines: $lines,
            merchandiseSubtotal: round($subtotal, 2),
            shippingFee: $shippingFee,
            rawCode: $code !== null ? (string) $code : null,
            lockForUpdate: $lockForUpdate,
            customer: $customer ?? $cart->customer,
        );
    }

    /**
     * @param  list<array{key?: string, product_id: int|null, quantity: int, unit_price: float, gross_line: float}>  $lineDrafts
     * @return array{
     *     merchandise_discount: float,
     *     shipping_discount: float,
     *     line_allocations: array<string, float>,
     *     applied: list<array<string, mixed>>,
     *     discounts: list<Discount>,
     *     discount_error: string|null
     * }
     */
    public function resolveForLineDrafts(
        array $lineDrafts,
        float $shippingFee,
        ?string $rawCode,
        bool $lockForUpdate = false,
        ?\App\Models\Customer $customer = null,
    ): array {

        $productIds = collect($lineDrafts)->pluck('product_id')->filter()->unique()->values()->all();
        $collectionsByProduct = Product::query()
            ->whereIn('id', $productIds)
            ->with('collections:id')
            ->get()
            ->mapWithKeys(fn (Product $product): array => [
                $product->id => $product->collections->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ]);

        $lines = [];
        $subtotal = 0.0;

        foreach ($lineDrafts as $index => $draft) {
            $productId = $draft['product_id'] !== null ? (int) $draft['product_id'] : null;
            $lineSubtotal = round((float) $draft['gross_line'], 2);
            $subtotal += $lineSubtotal;
            $key = (string) ($draft['key'] ?? $index);

            $lines[] = [
                'key' => $key,
                'product_id' => $productId,
                'collection_ids' => $productId !== null ? ($collectionsByProduct[$productId] ?? []) : [],
                'quantity' => (int) $draft['quantity'],
                'unit_price' => (float) $draft['unit_price'],
                'line_subtotal' => $lineSubtotal,
            ];
        }

        return $this->engine->resolve(
            lines: $lines,
            merchandiseSubtotal: round($subtotal, 2),
            shippingFee: $shippingFee,
            rawCode: $rawCode,
            lockForUpdate: $lockForUpdate,
            customer: $customer,
        );
    }

    public function calculateAmount(Discount $discount, float $subtotal): float
    {
        if ($subtotal <= 0) {
            return 0.0;
        }

        $raw = $discount->type === DiscountType::Percentage
            ? round($subtotal * ((float) $discount->value / 100), 2)
            : (float) $discount->value;

        if ($discount->max_discount_amount !== null) {
            $raw = min($raw, (float) $discount->max_discount_amount);
        }

        return round(max(0.0, min($raw, $subtotal)), 2);
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePayload(array $data, bool $partial = false): array
    {
        $payload = [];

        $fields = [
            'title', 'method', 'class', 'code', 'type', 'applies_to', 'customer_eligibility', 'value',
            'min_subtotal', 'max_discount_amount', 'once_per_order',
            'combines_with_product', 'combines_with_order', 'combines_with_shipping',
            'bxgy_buy_quantity', 'bxgy_get_quantity', 'bxgy_get_value_type', 'bxgy_get_value',
            'usage_limit', 'is_active', 'starts_at', 'ends_at',
        ];

        foreach ($fields as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $payload[$field] = $data[$field];
        }

        if (array_key_exists('code', $payload)) {
            $code = $payload['code'];
            $payload['code'] = $code !== null && trim((string) $code) !== ''
                ? self::normalizeCode((string) $code)
                : null;
        }

        if (! $partial) {
            $payload['method'] = $payload['method'] ?? DiscountMethod::Code->value;
            $payload['class'] = $payload['class'] ?? DiscountClass::Order->value;
            $payload['applies_to'] = $payload['applies_to'] ?? DiscountAppliesTo::All->value;
            $payload['customer_eligibility'] = $payload['customer_eligibility']
                ?? \App\Enums\DiscountCustomerEligibility::All->value;
            $payload['title'] = filled($payload['title'] ?? null)
                ? trim((string) $payload['title'])
                : ($payload['code'] ?? ($payload['class'] ?? 'Discount'));
        } elseif (array_key_exists('title', $payload) && $payload['title'] !== null) {
            $payload['title'] = trim((string) $payload['title']);
        }

        if (($payload['method'] ?? null) === DiscountMethod::Automatic->value) {
            // Keep a unique internal code for schema uniqueness; never shown for automatic discounts.
            if (! $partial || ! array_key_exists('code', $payload) || blank($payload['code'])) {
                $payload['code'] = '__AUTO__'.strtoupper(Str::random(12));
            }
        }

        if (($payload['class'] ?? null) === DiscountClass::Shipping->value && ! array_key_exists('value', $payload) && ! $partial) {
            $payload['type'] = DiscountType::Percentage->value;
            $payload['value'] = 100;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     collection_ids: list<int>,
     *     product_ids: list<int>,
     *     buy_collection_ids: list<int>,
     *     buy_product_ids: list<int>,
     *     get_collection_ids: list<int>,
     *     get_product_ids: list<int>
     * }|null
     */
    private function extractTargets(array $data): ?array
    {
        $keys = [
            'collection_ids',
            'product_ids',
            'buy_collection_ids',
            'buy_product_ids',
            'get_collection_ids',
            'get_product_ids',
        ];

        $present = false;
        foreach ($keys as $key) {
            if (array_key_exists($key, $data)) {
                $present = true;
                break;
            }
        }

        if (! $present) {
            return null;
        }

        $normalize = static function (mixed $value): array {
            if (! is_array($value)) {
                return [];
            }

            return array_values(array_unique(array_map('intval', $value)));
        };

        return [
            'collection_ids' => $normalize($data['collection_ids'] ?? []),
            'product_ids' => $normalize($data['product_ids'] ?? []),
            'buy_collection_ids' => $normalize($data['buy_collection_ids'] ?? []),
            'buy_product_ids' => $normalize($data['buy_product_ids'] ?? []),
            'get_collection_ids' => $normalize($data['get_collection_ids'] ?? []),
            'get_product_ids' => $normalize($data['get_product_ids'] ?? []),
        ];
    }

    /**
     * @param  array{
     *     collection_ids: list<int>,
     *     product_ids: list<int>,
     *     buy_collection_ids: list<int>,
     *     buy_product_ids: list<int>,
     *     get_collection_ids: list<int>,
     *     get_product_ids: list<int>
     * }  $targets
     */
    private function syncTargets(Discount $discount, array $targets): void
    {
        $now = now();

        DB::table('discount_collection')->where('discount_id', $discount->id)->delete();
        $collectionRows = [];
        foreach ([
            'applies' => $targets['collection_ids'],
            'buy' => $targets['buy_collection_ids'],
            'get' => $targets['get_collection_ids'],
        ] as $role => $ids) {
            foreach ($ids as $id) {
                $collectionRows[] = [
                    'discount_id' => $discount->id,
                    'collection_id' => $id,
                    'role' => $role,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        if ($collectionRows !== []) {
            DB::table('discount_collection')->insert($collectionRows);
        }

        DB::table('discount_product')->where('discount_id', $discount->id)->delete();
        $productRows = [];
        foreach ([
            'applies' => $targets['product_ids'],
            'buy' => $targets['buy_product_ids'],
            'get' => $targets['get_product_ids'],
        ] as $role => $ids) {
            foreach ($ids as $id) {
                $productRows[] = [
                    'discount_id' => $discount->id,
                    'product_id' => $id,
                    'role' => $role,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        if ($productRows !== []) {
            DB::table('discount_product')->insert($productRows);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncCustomerSegments(Discount $discount, array $data): void
    {
        $eligibility = $data['customer_eligibility']
            ?? $discount->customer_eligibility?->value
            ?? \App\Enums\DiscountCustomerEligibility::All->value;

        if ($eligibility !== \App\Enums\DiscountCustomerEligibility::SpecificSegments->value) {
            $discount->customerSegments()->sync([]);

            return;
        }

        $ids = $data['customer_segment_ids'] ?? [];
        if (! is_array($ids)) {
            $ids = [];
        }

        $discount->customerSegments()->sync(array_values(array_unique(array_map('intval', $ids))));
    }
}
