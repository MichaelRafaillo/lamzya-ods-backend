<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Adapters\Meta;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class MetaGraphClient
{
    private const BASE_URL = 'https://graph.facebook.com';

    private string $version;

    public function __construct()
    {
        $this->version = (string) config('sales_channels.meta.graph_version', 'v21.0');
    }

    public function versioned(): string
    {
        return self::BASE_URL . '/' . $this->version;
    }

    public function base(): string
    {
        return self::BASE_URL;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    public function get(string $accessToken, string $endpoint, array $query = []): Response
    {
        return $this->client($accessToken)->get($this->versioned() . '/' . ltrim($endpoint, '/'), $query);
    }

    /**
     * Follow Graph API paging.next and return every data row.
     *
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    public function getAllData(string $accessToken, string $endpoint, array $query = [], int $maxPages = 20): array
    {
        $items = [];
        $response = $this->get($accessToken, $endpoint, $query);
        $page = 0;

        while ($page < $maxPages) {
            $page++;

            if (! $response->successful()) {
                break;
            }

            foreach (($response->json('data') ?? []) as $row) {
                if (is_array($row)) {
                    $items[] = $row;
                }
            }

            $next = $response->json('paging.next');
            if (! is_string($next) || $next === '') {
                break;
            }

            $response = $this->client($accessToken)->get($next);
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function post(string $accessToken, string $endpoint, array $data = []): Response
    {
        return $this->client($accessToken)->post($this->versioned() . '/' . ltrim($endpoint, '/'), $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function delete(string $accessToken, string $endpoint, array $data = []): Response
    {
        return $this->client($accessToken)->delete($this->versioned() . '/' . ltrim($endpoint, '/'), $data);
    }

    /**
     * Exchange a short-lived code for an access token.
     *
     * @return array<string, mixed>
     */
    public function exchangeCode(string $appId, string $appSecret, string $redirectUri, string $code): array
    {
        $response = Http::get($this->versioned() . '/oauth/access_token', [
            'client_id' => $appId,
            'client_secret' => $appSecret,
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);

        return $response->json() ?? [];
    }

    /**
     * Exchange a short-lived token for a long-lived token.
     *
     * @return array<string, mixed>
     */
    public function exchangeForLongLived(string $appId, string $appSecret, string $shortLivedToken): array
    {
        $response = Http::get($this->versioned() . '/oauth/access_token', [
            'grant_type' => 'fb_exchange_token',
            'client_id' => $appId,
            'client_secret' => $appSecret,
            'fb_exchange_token' => $shortLivedToken,
        ]);

        return $response->json() ?? [];
    }

    private function client(string $accessToken): PendingRequest
    {
        return Http::withToken($accessToken)
            ->timeout(30)
            ->retry(2, 500);
    }
}
