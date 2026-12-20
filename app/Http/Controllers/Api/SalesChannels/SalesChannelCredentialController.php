<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SalesChannels;

use App\Enums\SalesChannelConnectionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SalesChannels\UpdateCredentialRequest;
use App\Services\SalesChannels\ChannelManager;
use App\Services\SalesChannels\Support\EncryptedCredentials;
use Illuminate\Http\JsonResponse;

class SalesChannelCredentialController extends Controller
{
    public function __construct(
        private readonly ChannelManager $manager,
    ) {}

    public function update(UpdateCredentialRequest $request, string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('manageCredentials', $connection);
        $validated = $request->validated();

        EncryptedCredentials::update($connection, $validated);
        $connection->load('credentials');

        $credential = $connection->credentials;
        if ($credential?->hasAppCredentials()
            && in_array($connection->status, [
                SalesChannelConnectionStatus::NotConnected,
                SalesChannelConnectionStatus::RequiresConfiguration,
                SalesChannelConnectionStatus::Disconnected,
            ], true)
            && ! $credential->hasAccessToken()) {
            $connection->update(['status' => SalesChannelConnectionStatus::NotConnected]);
        }

        return response()->json([
            'message' => 'Credentials updated successfully.',
            'data' => EncryptedCredentials::masked($connection->refresh()),
        ]);
    }
}
