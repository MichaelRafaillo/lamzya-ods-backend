<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\MediaStorage;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductImage extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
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
            'product_id' => 'integer',
            'sort_order' => 'integer',
            'is_primary' => 'boolean',
        ];
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): ?string => self::publicUrl($this->path));
    }

    public static function publicUrl(?string $path): ?string
    {
        return MediaStorage::url($path);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
