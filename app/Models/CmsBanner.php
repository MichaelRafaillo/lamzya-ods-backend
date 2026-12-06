<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAppLogs;
use App\Support\MediaStorage;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class CmsBanner extends Model
{
    use HasAppLogs;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'subtitle',
        'placement',
        'image_path',
        'mobile_image_path',
        'cta_label',
        'cta_url',
        'sort_order',
        'is_active',
        'starts_at',
        'ends_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'placement' => 'home_hero',
        'sort_order' => 0,
        'is_active' => true,
    ];

    /**
     * @var list<string>
     */
    protected $appends = [
        'image_url',
        'mobile_image_url',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => MediaStorage::url($this->image_path));
    }

    protected function mobileImageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => MediaStorage::url($this->mobile_image_path));
    }
}
