<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Order;
use App\Services\Admin\AppLogService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendOrderConfirmationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $orderId,
    ) {
        $this->afterCommit();
    }

    public function handle(AppLogService $appLogs): void
    {
        $order = Order::query()->with('items')->find($this->orderId);
        if (! $order) {
            return;
        }

        $email = $order->customer_snapshot['email'] ?? null;

        Log::info('Storefront order confirmation processed.', [
            'order_id' => $order->id,
            'order_number' => $order->number,
            'customer_email' => $email,
            'total_price' => $order->total_price,
        ]);

        $appLogs->info(
            $order,
            'Order confirmation dispatched',
            $email ? "Confirmation queued for {$email}" : 'Confirmation processed (phone-only order)',
        );
    }
}
