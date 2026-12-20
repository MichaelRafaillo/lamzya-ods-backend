<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesChannelTrackingConfig extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'connection_id',
        'pixel_enabled',
        'capi_enabled',
        'pixel_id',
        'event_toggles',
        'respect_consent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pixel_enabled' => 'boolean',
            'capi_enabled' => 'boolean',
            'event_toggles' => 'array',
            'respect_consent' => 'boolean',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(SalesChannelConnection::class, 'connection_id');
    }
}
