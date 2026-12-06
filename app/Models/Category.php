<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CategoryStatus;
use App\Support\MediaStorage;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'image_path',
        'sort_order',
        'status',
        'meta_title',
        'meta_description',
    ];

    /**
     * @var list<string>
     */
    protected $appends = [
        'image_url',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'status' => CategoryStatus::class,
        ];
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => MediaStorage::url($this->image_path));
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
