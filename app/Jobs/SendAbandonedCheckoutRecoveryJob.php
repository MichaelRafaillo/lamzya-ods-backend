<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\CheckoutEmailStatus;
use App\Enums\CheckoutRecoveryStatus;
use App\Mail\AbandonedCheckoutRecoveryMail;
use App\Models\Cart;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendAbandonedCheckoutRecoveryJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $cartId,
    ) {
        $this->afterCommit();
    }

    public function handle(): void
    {
        if (! config('lamzya.abandoned_checkout.recovery_mail_enabled')) {
            Log::info('Abandoned checkout recovery skipped; mail not enabled.', [
                'cart_id' => $this->cartId,
            ]);

            return;
        }

        $cart = Cart::query()->find($this->cartId);
        if (! $cart || ! filled($cart->email)) {
            return;
        }

        if ($cart->recovery_status === CheckoutRecoveryStatus::Recovered) {
            return;
        }

        $recoveryUrl = rtrim((string) config('lamzya.storefront_url'), '/')
            .'/checkout?recover='.urlencode((string) $cart->token);

        Mail::to($cart->email)->send(new AbandonedCheckoutRecoveryMail($cart, $recoveryUrl));

        $cart->update([
            'email_status' => CheckoutEmailStatus::Sent,
            'recovery_email_sent_at' => now(),
        ]);
    }
}
