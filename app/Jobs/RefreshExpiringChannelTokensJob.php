<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SalesChannelConnectionStatus;
use App\Models\SalesChannelConnection;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RefreshExpiringChannelTokensJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        SalesChannelConnection::query()
            ->whereHas('provider', fn ($query) => $query->whereIn('key', ['meta', 'google']))
            ->whereIn('status', [
                SalesChannelConnectionStatus::Connected,
                SalesChannelConnectionStatus::AuthExpired,
            ])
            ->whereNotNull('token_expires_at')
            ->where(function ($query): void {
                $query->where(function ($meta): void {
                    $meta->whereHas('provider', fn ($provider) => $provider->where('key', 'meta'))
                        ->where('token_expires_at', '<=', now()->addDays(7));
                })->orWhere(function ($google): void {
                    $google->whereHas('provider', fn ($provider) => $provider->where('key', 'google'))
                        ->where('token_expires_at', '<=', now()->addMinutes(15));
                });
            })
            ->pluck('id')
            ->each(fn (int $connectionId) => RefreshChannelTokenJob::dispatch($connectionId));
    }
}
