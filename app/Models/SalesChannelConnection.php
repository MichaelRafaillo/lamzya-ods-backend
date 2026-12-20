<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SalesChannelConnectionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalesChannelConnection extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'provider_id',
        'status',
        'health',
        'connected_at',
        'last_sync_at',
        'token_expires_at',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SalesChannelConnectionStatus::class,
            'connected_at' => 'datetime',
            'last_sync_at' => 'datetime',
            'token_expires_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(SalesChannelProvider::class, 'provider_id');
    }

    public function credentials(): HasOne
    {
        return $this->hasOne(SalesChannelCredential::class, 'connection_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(SalesChannelAsset::class, 'connection_id');
    }

    public function productLinks(): HasMany
    {
        return $this->hasMany(SalesChannelProductLink::class, 'connection_id');
    }

    public function trackingConfig(): HasOne
    {
        return $this->hasOne(SalesChannelTrackingConfig::class, 'connection_id');
    }

    public function syncRuns(): HasMany
    {
        return $this->hasMany(SalesChannelSyncRun::class, 'connection_id');
    }

    public function eventDeliveries(): HasMany
    {
        return $this->hasMany(SalesChannelEventDelivery::class, 'connection_id');
    }

    public function selectedAsset(string $type): ?SalesChannelAsset
    {
        if ($this->relationLoaded('assets')) {
            return $this->assets->first(
                fn (SalesChannelAsset $asset): bool => $asset->type === $type && $asset->is_selected,
            );
        }

        return $this->assets()
            ->where('type', $type)
            ->where('is_selected', true)
            ->first();
    }
}
