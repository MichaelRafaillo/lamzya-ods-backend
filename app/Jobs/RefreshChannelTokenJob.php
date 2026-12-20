<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SalesChannelConnectionStatus;
use App\Models\SalesChannelConnection;
use App\Services\SalesChannels\Adapters\Google\GoogleAdapter;
use App\Services\SalesChannels\Adapters\Meta\MetaGraphClient;
use App\Services\SalesChannels\Support\EncryptedCredentials;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RefreshChannelTokenJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $backoff = 300;

    public function __construct(
        private readonly int $connectionId,
    ) {}

    public function handle(MetaGraphClient $graph, GoogleAdapter $google): void
    {
        $connection = SalesChannelConnection::query()
            ->with(['provider', 'credentials'])
            ->find($this->connectionId);

        if (! $connection || ! $connection->provider) {
            return;
        }

        if ($connection->provider->key === 'google') {
            $this->refreshGoogle($connection, $google);

            return;
        }

        if ($connection->provider->key !== 'meta') {
            return;
        }

        $credential = $connection->credentials;

        if (! $credential || ! $credential->hasAccessToken() || ! $credential->hasAppCredentials()) {
            return;
        }

        // Only refresh if token expires within 7 days
        if ($connection->token_expires_at && $connection->token_expires_at->isAfter(now()->addDays(7))) {
            return;
        }

        try {
            $result = $graph->exchangeForLongLived(
                $credential->app_id,
                $credential->app_secret,
                $credential->access_token,
            );

            $newToken = $result['access_token'] ?? null;

            if (! $newToken) {
                Log::warning('RefreshChannelTokenJob: no new token received', [
                    'connection_id' => $this->connectionId,
                ]);
                $connection->update(['status' => SalesChannelConnectionStatus::AuthExpired]);

                return;
            }

            $expiresIn = (int) ($result['expires_in'] ?? 5184000);

            EncryptedCredentials::update($connection, [
                'access_token' => $newToken,
            ]);

            $connection->update([
                'token_expires_at' => now()->addSeconds($expiresIn),
                'status' => SalesChannelConnectionStatus::Connected,
            ]);

            Log::info('RefreshChannelTokenJob: token refreshed', ['connection_id' => $this->connectionId]);
        } catch (\Throwable $e) {
            Log::error('RefreshChannelTokenJob failed', [
                'connection_id' => $this->connectionId,
                'error' => $e->getMessage(),
            ]);

            $connection->update(['status' => SalesChannelConnectionStatus::AuthExpired]);
        }
    }

    private function refreshGoogle(SalesChannelConnection $connection, GoogleAdapter $google): void
    {
        if ($connection->token_expires_at && $connection->token_expires_at->isAfter(now()->addMinutes(15))) {
            return;
        }

        try {
            $google->refreshAccessToken($connection);
            Log::info('RefreshChannelTokenJob: Google token refreshed', ['connection_id' => $this->connectionId]);
        } catch (\Throwable $e) {
            Log::error('RefreshChannelTokenJob: Google refresh failed', [
                'connection_id' => $this->connectionId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
