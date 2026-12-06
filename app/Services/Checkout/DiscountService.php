<?php

declare(strict_types=1);

namespace App\Services\Checkout;

use App\Enums\DiscountType;
use App\Models\Discount;
use App\Services\Admin\AppLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DiscountService
{
    public function __construct(
        private readonly AppLogService $appLogs,
    ) {}

    /**
     * @param  array{search?: string, is_active?: bool|string, type?: string, per_page?: int}  $filters
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $query = Discount::query()->latest('id');

        if (! empty($filters['search'])) {
            $search = strtoupper(trim((string) $filters['search']));
            $query->where('code', 'like', "%{$search}%");
        }

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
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
            $data['code'] = self::normalizeCode((string) $data['code']);
            $discount = Discount::query()->create($data);
            $this->appLogs->info($discount, 'Discount created', $discount->code);

            return $discount;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Discount $discount, array $data): Discount
    {
        return DB::transaction(function () use ($discount, $data): Discount {
            if (array_key_exists('code', $data)) {
                $data['code'] = self::normalizeCode((string) $data['code']);
            }

            $discount->update($data);
            $refreshed = $discount->refresh();
            $this->appLogs->info($refreshed, 'Discount updated', $refreshed->code);

            return $refreshed;
        });
    }

    public function delete(Discount $discount): void
    {
        DB::transaction(function () use ($discount): void {
            $this->appLogs->info($discount, 'Discount deleted', $discount->code);
            $discount->delete();
        });
    }

    /**
     * @return array{discount: Discount, amount: float}
     */
    public function evaluate(string $rawCode, float $subtotal, bool $lockForUpdate = false): array
    {
        $code = self::normalizeCode($rawCode);

        $query = Discount::query()->where('code', $code);
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $discount = $query->first();

        if (! $discount || ! $discount->is_active) {
            throw ValidationException::withMessages([
                'discount_code' => ['Invalid or inactive discount code.'],
            ]);
        }

        $now = now();
        if ($discount->starts_at !== null && $discount->starts_at->isAfter($now)) {
            throw ValidationException::withMessages([
                'discount_code' => ['This discount code is not active yet.'],
            ]);
        }

        if ($discount->ends_at !== null && $discount->ends_at->isBefore($now)) {
            throw ValidationException::withMessages([
                'discount_code' => ['This discount code has expired.'],
            ]);
        }

        if ($discount->usage_limit !== null && $discount->used_count >= $discount->usage_limit) {
            throw ValidationException::withMessages([
                'discount_code' => ['This discount code has reached its usage limit.'],
            ]);
        }

        if ($discount->min_subtotal !== null && $subtotal < (float) $discount->min_subtotal) {
            throw ValidationException::withMessages([
                'discount_code' => [sprintf('Minimum order subtotal of %.2f is required for this code.', (float) $discount->min_subtotal)],
            ]);
        }

        $amount = $this->calculateAmount($discount, $subtotal);

        return [
            'discount' => $discount,
            'amount' => $amount,
        ];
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
}
