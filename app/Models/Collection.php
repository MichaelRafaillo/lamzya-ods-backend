<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CollectionMatch;
use App\Enums\CollectionSort;
use App\Enums\CollectionStatus;
use App\Enums\CollectionType;
use App\Support\MediaStorage;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Collection extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'subtitle',
        'description',
        'image_path',
        'sort_order',
        'status',
        'type',
        'match',
        'sort',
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
            'status' => CollectionStatus::class,
            'type' => CollectionType::class,
            'match' => CollectionMatch::class,
            'sort' => CollectionSort::class,
        ];
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => MediaStorage::url($this->image_path));
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)
            ->withPivot('position')
            ->withTimestamps()
            ->orderByPivot('position');
    }

    public function rules(): HasMany
    {
        return $this->hasMany(CollectionRule::class)->orderBy('sort_order');
    }

    public function isAutomated(): bool
    {
        return $this->type === CollectionType::Automated;
    }
}
