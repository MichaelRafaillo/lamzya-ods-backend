<?php

declare(strict_types=1);

namespace App\Services\SalesChannels\Adapters\Google;

use Illuminate\Support\Facades\Http;

final class GoogleOAuthClient
{
    /**
     * @return array<string, mixed>
     */
    public function exchangeCode(string $clientId, string $clientSecret, string $redirectUri, string $code): array
    {
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
        ]);

        return $response->json() ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function refresh(string $clientId, string $clientSecret, string $refreshToken): array
    {
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);

        return $response->json() ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function userInfo(string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->timeout(20)
            ->get('https://www.googleapis.com/oauth2/v2/userinfo');

        return $response->json() ?? [];
    }

    public function revoke(string $token): void
    {
        Http::asForm()->post('https://oauth2.googleapis.com/revoke', [
            'token' => $token,
        ]);
    }
}
