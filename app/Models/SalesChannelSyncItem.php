<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesChannelSyncItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'sync_run_id',
        'product_id',
        'product_variant_id',
        'status',
        'message',
    ];

    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(SalesChannelSyncRun::class, 'sync_run_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
