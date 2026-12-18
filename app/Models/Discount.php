<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiscountAppliesTo;
use App\Enums\DiscountClass;
use App\Enums\DiscountCustomerEligibility;
use App\Enums\DiscountMethod;
use App\Enums\DiscountType;
use App\Models\Concerns\HasAppLogs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Discount extends Model
{
    use HasAppLogs;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'method',
        'class',
        'code',
        'type',
        'applies_to',
        'customer_eligibility',
        'value',
        'min_subtotal',
        'max_discount_amount',
        'once_per_order',
        'combines_with_product',
        'combines_with_order',
        'combines_with_shipping',
        'bxgy_buy_quantity',
        'bxgy_get_quantity',
        'bxgy_get_value_type',
        'bxgy_get_value',
        'usage_limit',
        'used_count',
        'is_active',
        'starts_at',
        'ends_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'method' => 'code',
        'class' => 'order',
        'applies_to' => 'all',
        'customer_eligibility' => 'all',
        'once_per_order' => true,
        'combines_with_product' => false,
        'combines_with_order' => false,
        'combines_with_shipping' => false,
        'used_count' => 0,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => DiscountMethod::class,
            'class' => DiscountClass::class,
            'type' => DiscountType::class,
            'applies_to' => DiscountAppliesTo::class,
            'customer_eligibility' => DiscountCustomerEligibility::class,
            'value' => 'decimal:2',
            'min_subtotal' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'once_per_order' => 'boolean',
            'combines_with_product' => 'boolean',
            'combines_with_order' => 'boolean',
            'combines_with_shipping' => 'boolean',
            'bxgy_buy_quantity' => 'integer',
            'bxgy_get_quantity' => 'integer',
            'bxgy_get_value_type' => DiscountType::class,
            'bxgy_get_value' => 'decimal:2',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(Collection::class, 'discount_collection')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'discount_product')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function customerSegments(): BelongsToMany
    {
        return $this->belongsToMany(CustomerSegment::class, 'discount_customer_segment')
            ->withTimestamps();
    }

    public function displayTitle(): string
    {
        if (filled($this->title)) {
            return (string) $this->title;
        }

        if (filled($this->code)) {
            return (string) $this->code;
        }

        return $this->class?->label() ?? 'Discount';
    }

    public function statusKey(): string
    {
        if (! $this->is_active) {
            return 'disabled';
        }

        $now = now();
        if ($this->starts_at !== null && $this->starts_at->isAfter($now)) {
            return 'scheduled';
        }

        if ($this->ends_at !== null && $this->ends_at->isBefore($now)) {
            return 'expired';
        }

        return 'active';
    }

    public function isCurrentlyAvailable(): bool
    {
        return $this->statusKey() === 'active'
            && ($this->usage_limit === null || $this->used_count < $this->usage_limit);
    }
}
