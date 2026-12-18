<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\AiException;
use App\Models\AiSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OpenAiClient
{
    private const CHAT_URL = 'https://api.openai.com/v1/chat/completions';

    public function __construct(
        private readonly AiSettingService $settings,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @return array{
     *     type: 'message'|'tool_calls',
     *     content: string|null,
     *     tool_calls: list<array{id: string, name: string, arguments: array<string, mixed>}>,
     *     assistant_message: array<string, mixed>,
     *     model: string,
     *     usage: array<string, mixed>|null
     * }
     */
    public function chat(array $messages, ?int $maxTokens = 1200, array $tools = []): array
    {
        $settings = $this->requireReadySettings();

        return $this->requestChat($settings, $messages, $maxTokens, $tools);
    }

    /**
     * @return array{ok: bool, message: string, model: string|null}
     */
    public function testConnection(): array
    {
        $settings = $this->requireReadySettings(requireEnabled: false);

        $result = $this->requestChat($settings, [
            ['role' => 'user', 'content' => 'Reply with exactly: OK'],
        ], 16, []);

        return [
            'ok' => true,
            'message' => 'OpenAI connection succeeded.',
            'model' => $result['model'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @return array{
     *     type: 'message'|'tool_calls',
     *     content: string|null,
     *     tool_calls: list<array{id: string, name: string, arguments: array<string, mixed>}>,
     *     assistant_message: array<string, mixed>,
     *     model: string,
     *     usage: array<string, mixed>|null
     * }
     */
    private function requestChat(
        AiSetting $settings,
        array $messages,
        ?int $maxTokens,
        array $tools,
    ): array {
        $payload = [
            'model' => $settings->model,
            'messages' => $messages,
        ];

        if ($maxTokens !== null) {
            $payload['max_tokens'] = $maxTokens;
        }

        if ($tools !== []) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        try {
            $response = Http::withToken((string) $settings->api_key)
                ->acceptJson()
                ->timeout(90)
                ->post(self::CHAT_URL, $payload);
        } catch (ConnectionException $e) {
            throw new AiException('Unable to reach OpenAI. Check network connectivity.', 502);
        }

        if ($response->failed()) {
            $errorMessage = data_get($response->json(), 'error.message');
            $fallback = 'OpenAI request failed (HTTP '.$response->status().').';

            throw new AiException(
                is_string($errorMessage) && $errorMessage !== '' ? $errorMessage : $fallback,
                $response->status() >= 500 ? 502 : 422,
            );
        }

        /** @var array<string, mixed>|null $assistantMessage */
        $assistantMessage = data_get($response->json(), 'choices.0.message');

        if (! is_array($assistantMessage)) {
            throw new AiException('OpenAI returned an invalid assistant message.', 502);
        }

        /** @var array<string, mixed>|null $usage */
        $usage = data_get($response->json(), 'usage');
        $model = (string) data_get($response->json(), 'model', $settings->model);

        $rawToolCalls = data_get($assistantMessage, 'tool_calls');
        if (is_array($rawToolCalls) && $rawToolCalls !== []) {
            $toolCalls = [];

            foreach ($rawToolCalls as $call) {
                if (! is_array($call)) {
                    continue;
                }

                $id = (string) ($call['id'] ?? '');
                $name = (string) data_get($call, 'function.name', '');
                $argumentsJson = (string) data_get($call, 'function.arguments', '{}');
                /** @var array<string, mixed> $arguments */
                $arguments = json_decode($argumentsJson, true);
                if (! is_array($arguments)) {
                    $arguments = [];
                }

                if ($id === '' || $name === '') {
                    continue;
                }

                $toolCalls[] = [
                    'id' => $id,
                    'name' => $name,
                    'arguments' => $arguments,
                ];
            }

            if ($toolCalls !== []) {
                return [
                    'type' => 'tool_calls',
                    'content' => is_string($assistantMessage['content'] ?? null)
                        ? trim((string) $assistantMessage['content'])
                        : null,
                    'tool_calls' => $toolCalls,
                    'assistant_message' => $assistantMessage,
                    'model' => $model,
                    'usage' => is_array($usage) ? $usage : null,
                ];
            }
        }

        $content = $assistantMessage['content'] ?? null;

        if (! is_string($content) || trim($content) === '') {
            throw new AiException('OpenAI returned an empty response.', 502);
        }

        return [
            'type' => 'message',
            'content' => trim($content),
            'tool_calls' => [],
            'assistant_message' => $assistantMessage,
            'model' => $model,
            'usage' => is_array($usage) ? $usage : null,
        ];
    }

    private function requireReadySettings(bool $requireEnabled = true): AiSetting
    {
        $settings = $this->settings->get();

        if ($requireEnabled && ! $settings->is_enabled) {
            throw new AiException('AI assistant is disabled. Enable it in Settings → AI.', 422);
        }

        if (! $settings->hasApiKey()) {
            throw new AiException('OpenAI API key is not configured. Add it in Settings → AI.', 422);
        }

        if (! filled($settings->model)) {
            throw new AiException('OpenAI model is not configured.', 422);
        }

        return $settings;
    }
}
