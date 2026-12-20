<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Adapters\TikTok;

use Illuminate\Support\Facades\Http;

final class TikTokOAuthClient
{
    /**
     * @return array<string, mixed>
     */
    public function exchangeCode(string $appId, string $secret, string $authCode): array
    {
        $response = Http::acceptJson()
            ->asJson()
            ->timeout(20)
            ->post(TikTokApiClient::BASE_URL . '/oauth2/access_token/', [
                'app_id' => $appId,
                'secret' => $secret,
                'auth_code' => $authCode,
            ]);

        return $response->json() ?? [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function authorizedAdvertisers(string $accessToken, string $appId, string $secret): array
    {
        $response = Http::withHeaders(['Access-Token' => $accessToken])
            ->acceptJson()
            ->timeout(20)
            ->get(TikTokApiClient::BASE_URL . '/oauth2/advertiser/get/', [
                'app_id' => $appId,
                'secret' => $secret,
            ]);

        if (! $response->successful() || (int) $response->json('code') !== 0) {
            return [];
        }

        $list = $response->json('data.list') ?? [];

        return is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
    }

    public function revoke(string $appId, string $secret, string $accessToken): void
    {
        Http::acceptJson()
            ->asJson()
            ->timeout(20)
            ->post(TikTokApiClient::BASE_URL . '/oauth2/revoke_token/', [
                'app_id' => $appId,
                'secret' => $secret,
                'access_token' => $accessToken,
            ]);
    }
}
