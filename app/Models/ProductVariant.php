<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VariantStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'title',
        'sku',
        'barcode',
        'selling_price',
        'compare_at_price',
        'cost_price',
        'weight',
        'is_default',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'selling_price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'weight' => 'decimal:3',
            'is_default' => 'boolean',
            'status' => VariantStatus::class,
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function optionValues(): BelongsToMany
    {
        return $this->belongsToMany(
            ProductOptionValue::class,
            'variant_option_values',
            'variant_id',
            'option_value_id',
        );
    }

    public function images(): HasMany
    {
        return $this->hasMany(VariantImage::class, 'variant_id')->orderBy('sort_order');
    }

    public function inventoryStock(): HasMany
    {
        return $this->hasMany(InventoryStock::class, 'variant_id');
    }
}
