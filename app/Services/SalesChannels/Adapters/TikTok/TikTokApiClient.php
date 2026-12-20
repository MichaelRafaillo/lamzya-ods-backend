<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Adapters\TikTok;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class TikTokApiClient
{
    public const BASE_URL = 'https://business-api.tiktok.com/open_api/v1.3';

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

    public function ok(Response $response): bool
    {
        return $response->successful() && (int) $response->json('code') === 0;
    }

    public function errorMessage(Response $response, string $fallback): string
    {
        $message = $response->json('message');

        return is_string($message) && $message !== '' ? $message : $fallback;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    public function getAll(
        string $accessToken,
        string $path,
        array $query = [],
        string $listKey = 'list',
        int $pageSize = 50,
    ): array {
        $items = [];
        $page = 1;
        $pages = 0;

        do {
            $pages++;
            $pageQuery = $query;
            $pageQuery['page'] = $page;
            $pageQuery['page_size'] = $pageSize;

            $response = $this->get($accessToken, $path, $pageQuery);
            if (! $this->ok($response)) {
                break;
            }

            $data = $response->json('data') ?? [];
            foreach (($data[$listKey] ?? []) as $row) {
                if (is_array($row)) {
                    $items[] = $row;
                }
            }

            $totalPage = (int) ($data['page_info']['total_page'] ?? 1);
            $page++;
        } while ($page <= $totalPage && $pages < 20);

        return $items;
    }

    private function client(string $accessToken): PendingRequest
    {
        return Http::withHeaders(['Access-Token' => $accessToken])
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->retry(2, 400);
    }
}
