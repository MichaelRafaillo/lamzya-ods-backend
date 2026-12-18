<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\UpdateAiSettingRequest;
use App\Models\User;
use App\Services\Ai\AiRateLimitService;
use App\Services\Ai\AiSettingService;
use App\Services\Ai\OpenAiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiSettingController extends Controller
{
    public function __construct(
        private readonly AiSettingService $settings,
        private readonly OpenAiClient $openAi,
        private readonly AiRateLimitService $rateLimits,
    ) {}

    public function status(Request $request): JsonResponse
    {
        $settings = $this->settings->get();
        /** @var User|null $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'is_enabled' => (bool) $settings->is_enabled,
                'has_api_key' => $settings->hasApiKey(),
                'is_ready' => $settings->is_enabled && $settings->hasApiKey(),
                'model' => $settings->model,
                'timezone' => (string) config('ai.timezone', config('app.timezone')),
                'rate_limits' => $user instanceof User ? $this->rateLimits->snapshot($user) : null,
            ],
        ]);
    }

    public function show(): JsonResponse
    {
        $settings = $this->settings->get();
        $this->authorize('view', $settings);

        return response()->json([
            'data' => $this->settings->toPublicArray($settings),
        ]);
    }

    public function update(UpdateAiSettingRequest $request): JsonResponse
    {
        $settings = $this->settings->get();
        $this->authorize('update', $settings);

        $updated = $this->settings->update($request->validated());

        return response()->json([
            'message' => 'AI settings updated successfully.',
            'data' => $this->settings->toPublicArray($updated),
        ]);
    }

    public function test(): JsonResponse
    {
        $settings = $this->settings->get();
        $this->authorize('test', $settings);

        $result = $this->openAi->testConnection();

        return response()->json([
            'message' => $result['message'],
            'data' => $result,
        ]);
    }
}
