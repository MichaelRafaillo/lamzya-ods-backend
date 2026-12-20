<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SalesChannels;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SalesChannels\ChannelManager;
use App\Services\SalesChannels\OAuth\OAuthStateStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SalesChannelOAuthController extends Controller
{
    public function __construct(
        private readonly ChannelManager $manager,
    ) {}

    /**
     * Start OAuth flow — returns the provider's authorization URL.
     */
    public function start(Request $request, string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('connect', $connection);

        /** @var User $user */
        $user = $request->user();

        $adapter = $this->manager->adapter($providerKey);
        $url = $adapter->connect($connection, ['user_id' => $user->id]);

        return response()->json([
            'data' => [
                'oauth_url' => $url,
            ],
        ]);
    }

    /**
     * Disconnect a channel (revoke tokens, clear assets).
     */
    public function disconnect(string $providerKey): JsonResponse
    {
        $connection = $this->manager->ensureConnection($providerKey);
        $this->authorize('disconnect', $connection);
        $this->manager->adapter($providerKey)->disconnect($connection);

        return response()->json([
            'message' => 'Channel disconnected successfully.',
        ]);
    }

    /**
     * OAuth callback (web/public) — redirects back to admin SPA.
     */
    public function callback(Request $request, string $providerKey): RedirectResponse
    {
        $state = (string) $request->query('state', '');
        $stateData = OAuthStateStore::consume($state);

        if (! $stateData || $stateData['provider_key'] !== $providerKey) {
            return redirect($this->adminRedirect($providerKey, 'error', 'Invalid or expired OAuth state.'));
        }

        $connection = $this->manager->ensureConnection($providerKey);
        $adapter = $this->manager->adapter($providerKey);

        try {
            $adapter->handleOAuthCallback($connection, $request->query());

            return redirect($this->adminRedirect($providerKey, 'success'));
        } catch (\Throwable $e) {
            return redirect($this->adminRedirect($providerKey, 'error', $e->getMessage()));
        }
    }

    private function adminRedirect(string $providerKey, string $status, ?string $message = null): string
    {
        $base = rtrim((string) config('app.frontend_url', config('app.url')), '/');
        $params = http_build_query(array_filter([
            'status' => $status,
            'message' => $message,
        ]));

        return "{$base}/sales-channels/{$providerKey}/oauth-callback?{$params}";
    }
}
