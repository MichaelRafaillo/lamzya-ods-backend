<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAppLogs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inventory extends Model
{
    use HasAppLogs;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'code',
        'address',
        'is_active',
        'is_storefront',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'is_storefront' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_storefront' => 'boolean',
        ];
    }

    public function stock(): HasMany
    {
        return $this->hasMany(InventoryStock::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class);
    }
}
