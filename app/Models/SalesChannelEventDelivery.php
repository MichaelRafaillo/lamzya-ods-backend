<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesChannelEventDelivery extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'connection_id',
        'event_id',
        'event_name',
        'channel',
        'status',
        'attempts',
        'payload',
        'response',
        'delivered_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'delivered_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(SalesChannelConnection::class, 'connection_id');
    }
}
