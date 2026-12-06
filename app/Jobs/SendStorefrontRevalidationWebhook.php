<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendStorefrontRevalidationWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    /**
     * @param  list<string>  $tags
     * @param  list<string>  $paths
     */
    public function __construct(
        public readonly array $tags,
        public readonly array $paths = [],
    ) {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $url = trim((string) config('services.storefront.revalidate_url'));

        if ($url === '') {
            return;
        }

        $secret = (string) config('services.storefront.revalidate_secret');
        $headers = ['Accept' => 'application/json'];

        if ($secret !== '') {
            $headers['X-Revalidate-Secret'] = $secret;
        }

        try {
            $response = Http::timeout(5)
                ->withHeaders($headers)
                ->post($url, [
                    'tags' => array_values(array_unique($this->tags)),
                    'paths' => array_values(array_unique($this->paths)),
                    'timestamp' => now()->toIso8601String(),
                ]);

            if ($response->failed()) {
                Log::warning('Storefront ISR revalidation returned non-success status.', [
                    'status' => $response->status(),
                    'tags' => $this->tags,
                    'paths' => $this->paths,
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning('Storefront ISR revalidation webhook failed.', [
                'error' => $exception->getMessage(),
                'tags' => $this->tags,
                'paths' => $this->paths,
            ]);
        }
    }
}
