<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Adapters\Google;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class GoogleMerchantClient
{
    private const BASE_URL = 'https://shoppingcontent.googleapis.com/content/v2.1';

    /**
     * @param  array<string, mixed>  $query
     */
    public function get(string $accessToken, string $path, array $query = []): Response
    {
        return $this->client($accessToken)->get(self::BASE_URL . '/' . ltrim($path, '/'), $query);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function post(string $accessToken, string $path, array $payload = []): Response
    {
        return $this->client($accessToken)->post(self::BASE_URL . '/' . ltrim($path, '/'), $payload);
    }

    public function delete(string $accessToken, string $path): Response
    {
        return $this->client($accessToken)->delete(self::BASE_URL . '/' . ltrim($path, '/'));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    public function getAll(string $accessToken, string $path, array $query = [], string $itemsKey = 'resources'): array
    {
        $items = [];
        $pageToken = null;
        $pages = 0;

        do {
            $pages++;
            $pageQuery = $query;
            if (is_string($pageToken) && $pageToken !== '') {
                $pageQuery['pageToken'] = $pageToken;
            }

            $response = $this->get($accessToken, $path, $pageQuery);
            if (! $response->successful()) {
                break;
            }

            foreach (($response->json($itemsKey) ?? []) as $row) {
                if (is_array($row)) {
                    $items[] = $row;
                }
            }

            $pageToken = $response->json('nextPageToken');
        } while (is_string($pageToken) && $pageToken !== '' && $pages < 20);

        return $items;
    }

    private function client(string $accessToken): PendingRequest
    {
        return Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(30)
            ->retry(2, 400);
    }
}
