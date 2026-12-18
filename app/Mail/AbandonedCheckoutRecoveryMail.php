<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Cart;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AbandonedCheckoutRecoveryMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly Cart $cart,
        public readonly string $recoveryUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'You left items in your cart',
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: $this->htmlBody(),
        );
    }

    private function htmlBody(): string
    {
        $name = e($this->cart->displayName());
        $url = e($this->recoveryUrl);

        return <<<HTML
            <p>Hi {$name},</p>
            <p>You left items in your cart. Complete your order here:</p>
            <p><a href="{$url}">{$url}</a></p>
            <p>— Lamzya</p>
            HTML;
    }
}
