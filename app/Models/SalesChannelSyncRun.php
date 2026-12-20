<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesChannelSyncRun extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'connection_id',
        'type',
        'status',
        'total',
        'succeeded',
        'failed',
        'triggered_by',
        'started_at',
        'finished_at',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(SalesChannelConnection::class, 'connection_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesChannelSyncItem::class, 'sync_run_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
