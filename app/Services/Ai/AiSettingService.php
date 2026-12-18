<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiSetting;

class AiSettingService
{
    public function get(): AiSetting
    {
        /** @var AiSetting $settings */
        $settings = AiSetting::query()->firstOrCreate(
            ['id' => AiSetting::SINGLETON_ID],
            [
                'model' => (string) config('ai.default_model', 'gpt-4o-mini'),
                'is_enabled' => false,
                'system_prompt' => (string) config('ai.default_system_prompt'),
            ],
        );

        return $settings;
    }

    /**
     * @param  array{api_key?: string|null, admin_api_key?: string|null, model?: string, is_enabled?: bool, system_prompt?: string|null}  $data
     */
    public function update(array $data): AiSetting
    {
        $settings = $this->get();

        if (array_key_exists('api_key', $data)) {
            $apiKey = $data['api_key'];

            // Blank / null keeps the existing key so the form can omit rotation.
            if (is_string($apiKey) && trim($apiKey) !== '') {
                $settings->api_key = trim($apiKey);
            }
        }

        if (array_key_exists('admin_api_key', $data)) {
            $adminKey = $data['admin_api_key'];

            if (is_string($adminKey) && trim($adminKey) !== '') {
                $settings->admin_api_key = trim($adminKey);
            }
        }

        if (array_key_exists('model', $data) && is_string($data['model']) && $data['model'] !== '') {
            $settings->model = $data['model'];
        }

        if (array_key_exists('is_enabled', $data)) {
            $settings->is_enabled = (bool) $data['is_enabled'];
        }

        if (array_key_exists('system_prompt', $data)) {
            $settings->system_prompt = $data['system_prompt'];
        }

        $settings->save();

        return $settings->fresh() ?? $settings;
    }

    /**
     * @return array{
     *     id: int,
     *     has_api_key: bool,
     *     api_key_masked: string|null,
     *     has_admin_api_key: bool,
     *     admin_api_key_masked: string|null,
     *     admin_api_key_from_env: bool,
     *     model: string,
     *     is_enabled: bool,
     *     system_prompt: string|null,
     *     updated_at: string|null
     * }
     */
    public function toPublicArray(AiSetting $settings): array
    {
        return [
            'id' => $settings->id,
            'has_api_key' => $settings->hasApiKey(),
            'api_key_masked' => $settings->maskedApiKey(),
            'has_admin_api_key' => $settings->hasAdminApiKey(),
            'admin_api_key_masked' => $settings->maskedAdminApiKey(),
            'admin_api_key_from_env' => filled(config('ai.openai_admin_api_key')),
            'model' => $settings->model,
            'is_enabled' => (bool) $settings->is_enabled,
            'system_prompt' => $settings->system_prompt,
            'updated_at' => $settings->updated_at?->toIso8601String(),
        ];
    }
}
