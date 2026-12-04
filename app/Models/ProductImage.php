<?php

declare(strict_types=1);

namespace App\Models;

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
        if (blank($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $storagePath = '/storage/'.$path;

        if (! app()->runningInConsole() && request()) {
            return request()->getSchemeAndHttpHost().$storagePath;
        }

        return rtrim((string) config('app.url'), '/').$storagePath;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
