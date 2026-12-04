<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InventoryTransactionType;
use App\Models\Concerns\HasAppLogs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class InventoryTransaction extends Model
{
    use HasAppLogs;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'inventory_id',
        'variant_id',
        'type',
        'quantity',
        'balance_after',
        'reference_type',
        'reference_id',
        'user_id',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inventory_id' => 'integer',
            'variant_id' => 'integer',
            'type' => InventoryTransactionType::class,
            'quantity' => 'integer',
            'balance_after' => 'integer',
            'user_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
