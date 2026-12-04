<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VariantImage extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'variant_id',
        'path',
        'sort_order',
        'is_primary',
    ];

    /**
     * @var list<string>
     */
    protected $appends = [
        'url',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'variant_id' => 'integer',
            'sort_order' => 'integer',
            'is_primary' => 'boolean',
        ];
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): ?string => ProductImage::publicUrl($this->path));
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
