<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InventoryTransferStatus;
use App\Models\Concerns\HasAppLogs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class InventoryTransfer extends Model
{
    use HasAppLogs;
    /**
     * @var list<string>
     */
    protected $fillable = [
        'from_inventory_id',
        'to_inventory_id',
        'status',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_inventory_id' => 'integer',
            'to_inventory_id' => 'integer',
            'status' => InventoryTransferStatus::class,
            'created_by' => 'integer',
        ];
    }

    public function fromInventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class, 'from_inventory_id');
    }

    public function toInventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class, 'to_inventory_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryTransferItem::class);
    }

    public function transactions(): MorphMany
    {
        return $this->morphMany(InventoryTransaction::class, 'reference');
    }
}
