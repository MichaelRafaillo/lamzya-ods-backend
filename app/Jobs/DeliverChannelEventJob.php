<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\SalesChannelConnection;
use App\Models\SalesChannelEventDelivery;
use App\Services\SalesChannels\ChannelManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class DeliverChannelEventJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        private readonly int $deliveryId,
    ) {}

    public function handle(ChannelManager $manager): void
    {
        $delivery = SalesChannelEventDelivery::query()
            ->with(['connection.provider', 'connection.credentials', 'connection.trackingConfig'])
            ->find($this->deliveryId);

        if (! $delivery) {
            Log::warning('DeliverChannelEventJob: delivery not found', ['delivery_id' => $this->deliveryId]);

            return;
        }

        $connection = $delivery->connection;

        if (! $connection || ! $connection->provider) {
            $delivery->update(['status' => 'failed', 'response' => 'Connection or provider missing.']);

            return;
        }

        $delivery->increment('attempts');

        try {
            $adapter = $manager->adapter($connection->provider->key);
            $result = $adapter->pushEvent($connection, $delivery->payload ?? []);

            $delivery->update([
                'status' => $result['success'] ? 'delivered' : 'failed',
                'response' => $result['response'] ?? $result['message'] ?? null,
                'delivered_at' => $result['success'] ? now() : null,
            ]);
        } catch (\Throwable $e) {
            Log::error('DeliverChannelEventJob failed', [
                'delivery_id' => $this->deliveryId,
                'channel' => $delivery->channel,
                'error' => $e->getMessage(),
            ]);

            $delivery->update([
                'status' => 'failed',
                'response' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
