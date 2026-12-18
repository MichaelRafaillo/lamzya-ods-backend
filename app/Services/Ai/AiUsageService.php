<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiUsageEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AiUsageService
{
    public function __construct(
        private readonly OpenAiPlatformUsageService $platformUsage,
    ) {}

    /**
     * @param  array{prompt_tokens?: int, completion_tokens?: int, total_tokens?: int}  $usage
     */
    public function recordChatTurn(
        User $user,
        int $conversationId,
        int $assistantMessageId,
        ?string $model,
        array $usage,
    ): AiUsageEvent {
        $prompt = max(0, (int) ($usage['prompt_tokens'] ?? 0));
        $completion = max(0, (int) ($usage['completion_tokens'] ?? 0));
        $total = max(0, (int) ($usage['total_tokens'] ?? ($prompt + $completion)));
        $resolvedModel = $model !== null && trim($model) !== '' ? trim($model) : null;

        return AiUsageEvent::query()->create([
            'user_id' => $user->id,
            'ai_conversation_id' => $conversationId,
            'ai_message_id' => $assistantMessageId,
            'source' => AiUsageEvent::SOURCE_CHAT,
            'model' => $resolvedModel,
            'prompt_tokens' => $prompt,
            'completion_tokens' => $completion,
            'total_tokens' => $total,
            'estimated_cost_usd' => $this->estimateCostUsd($resolvedModel, $prompt, $completion),
            'created_at' => now(),
        ]);
    }

    public function estimateCostUsd(?string $model, int $promptTokens, int $completionTokens): float
    {
        $rates = $this->ratesForModel($model);
        $input = ($promptTokens / 1_000_000) * (float) $rates['input_per_million'];
        $output = ($completionTokens / 1_000_000) * (float) $rates['output_per_million'];

        return round($input + $output, 6);
    }

    /**
     * @param  array{start_date?: string|null, end_date?: string|null}  $filters
     * @return array{
     *     summary: array<string, mixed>,
     *     daily: list<array<string, mixed>>,
     *     by_user: list<array<string, mixed>>,
     *     by_model: list<array<string, mixed>>,
     *     platform: array<string, mixed>,
     *     meta: array{start_date: string, end_date: string, timezone: string, pricing_note: string}
     * }
     */
    public function overview(array $filters = []): array
    {
        $timezone = (string) config('ai.timezone', config('app.timezone', 'UTC'));
        [$start, $end, $startDate, $endDate] = $this->resolveRange($filters, $timezone);
        $platform = $this->platformUsage->snapshot($startDate, $endDate, $timezone);

        $base = AiUsageEvent::query()
            ->where('source', AiUsageEvent::SOURCE_CHAT)
            ->whereBetween('created_at', [$start, $end]);

        $summaryRow = (clone $base)
            ->selectRaw('COUNT(*) as messages')
            ->selectRaw('COALESCE(SUM(prompt_tokens), 0) as prompt_tokens')
            ->selectRaw('COALESCE(SUM(completion_tokens), 0) as completion_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->selectRaw('COALESCE(SUM(estimated_cost_usd), 0) as estimated_cost_usd')
            ->selectRaw('COUNT(DISTINCT user_id) as unique_users')
            ->selectRaw('COUNT(DISTINCT ai_conversation_id) as conversations')
            ->first();

        $daily = (clone $base)
            ->selectRaw('DATE(created_at) as day')
            ->selectRaw('COUNT(*) as messages')
            ->selectRaw('COALESCE(SUM(prompt_tokens), 0) as prompt_tokens')
            ->selectRaw('COALESCE(SUM(completion_tokens), 0) as completion_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->selectRaw('COALESCE(SUM(estimated_cost_usd), 0) as estimated_cost_usd')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('day')
            ->get();

        $byUser = (clone $base)
            ->selectRaw('user_id')
            ->selectRaw('COUNT(*) as messages')
            ->selectRaw('COALESCE(SUM(prompt_tokens), 0) as prompt_tokens')
            ->selectRaw('COALESCE(SUM(completion_tokens), 0) as completion_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->selectRaw('COALESCE(SUM(estimated_cost_usd), 0) as estimated_cost_usd')
            ->groupBy('user_id')
            ->orderByDesc('total_tokens')
            ->limit(25)
            ->get();

        $userIds = $byUser->pluck('user_id')->filter()->all();
        /** @var Collection<int, User> $users */
        $users = $userIds === []
            ? collect()
            : User::query()->whereIn('id', $userIds)->get()->keyBy('id');

        $byModel = (clone $base)
            ->selectRaw('model')
            ->selectRaw('COUNT(*) as messages')
            ->selectRaw('COALESCE(SUM(prompt_tokens), 0) as prompt_tokens')
            ->selectRaw('COALESCE(SUM(completion_tokens), 0) as completion_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->selectRaw('COALESCE(SUM(estimated_cost_usd), 0) as estimated_cost_usd')
            ->groupBy('model')
            ->orderByDesc('total_tokens')
            ->get();

        return [
            'summary' => [
                'messages' => (int) ($summaryRow->messages ?? 0),
                'prompt_tokens' => (int) ($summaryRow->prompt_tokens ?? 0),
                'completion_tokens' => (int) ($summaryRow->completion_tokens ?? 0),
                'total_tokens' => (int) ($summaryRow->total_tokens ?? 0),
                'estimated_cost_usd' => round((float) ($summaryRow->estimated_cost_usd ?? 0), 6),
                'unique_users' => (int) ($summaryRow->unique_users ?? 0),
                'conversations' => (int) ($summaryRow->conversations ?? 0),
            ],
            'daily' => $this->fillDailySeries($daily, $startDate, $endDate, $timezone),
            'by_user' => $byUser->map(function ($row) use ($users): array {
                /** @var User|null $user */
                $user = $row->user_id ? $users->get((int) $row->user_id) : null;

                return [
                    'user_id' => $row->user_id ? (int) $row->user_id : null,
                    'name' => $user?->name ?? 'Deleted user',
                    'email' => $user?->email,
                    'username' => $user?->username,
                    'messages' => (int) $row->messages,
                    'prompt_tokens' => (int) $row->prompt_tokens,
                    'completion_tokens' => (int) $row->completion_tokens,
                    'total_tokens' => (int) $row->total_tokens,
                    'estimated_cost_usd' => round((float) $row->estimated_cost_usd, 6),
                ];
            })->values()->all(),
            'by_model' => $byModel->map(static fn ($row): array => [
                'model' => filled($row->model) ? (string) $row->model : 'unknown',
                'messages' => (int) $row->messages,
                'prompt_tokens' => (int) $row->prompt_tokens,
                'completion_tokens' => (int) $row->completion_tokens,
                'total_tokens' => (int) $row->total_tokens,
                'estimated_cost_usd' => round((float) $row->estimated_cost_usd, 6),
            ])->values()->all(),
            'platform' => $platform,
            'meta' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'timezone' => $timezone,
                'pricing_note' => 'Zyra cost is estimated from config list prices. OpenAI platform spend comes from the Costs API.',
            ],
        ];
    }

    /**
     * @return array{input_per_million: float, output_per_million: float}
     */
    private function ratesForModel(?string $model): array
    {
        $default = config('ai.pricing.default', [
            'input_per_million' => 0.15,
            'output_per_million' => 0.60,
        ]);
        $models = config('ai.pricing.models', []);

        if ($model !== null && isset($models[$model]) && is_array($models[$model])) {
            return [
                'input_per_million' => (float) ($models[$model]['input_per_million'] ?? $default['input_per_million']),
                'output_per_million' => (float) ($models[$model]['output_per_million'] ?? $default['output_per_million']),
            ];
        }

        return [
            'input_per_million' => (float) ($default['input_per_million'] ?? 0.15),
            'output_per_million' => (float) ($default['output_per_million'] ?? 0.60),
        ];
    }

    /**
     * @param  array{start_date?: string|null, end_date?: string|null}  $filters
     * @return array{0: Carbon, 1: Carbon, 2: string, 3: string}
     */
    private function resolveRange(array $filters, string $timezone): array
    {
        $endDate = $filters['end_date'] ?? Carbon::now($timezone)->toDateString();
        $startDate = $filters['start_date']
            ?? Carbon::parse($endDate, $timezone)->subDays(29)->toDateString();

        $start = Carbon::parse($startDate, $timezone)->startOfDay();
        $end = Carbon::parse($endDate, $timezone)->endOfDay();

        if ($start->greaterThan($end)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
            $startDate = $start->toDateString();
            $endDate = $end->toDateString();
        }

        // Cap range at 366 days.
        if ($start->diffInDays($end) > 366) {
            $start = $end->copy()->subDays(366)->startOfDay();
            $startDate = $start->toDateString();
        }

        return [$start, $end, $startDate, $endDate];
    }

    /**
     * @param  Collection<int, mixed>  $daily
     * @return list<array<string, mixed>>
     */
    private function fillDailySeries(Collection $daily, string $startDate, string $endDate, string $timezone): array
    {
        $byDay = [];
        foreach ($daily as $row) {
            $key = (string) $row->day;
            $byDay[$key] = [
                'date' => $key,
                'messages' => (int) $row->messages,
                'prompt_tokens' => (int) $row->prompt_tokens,
                'completion_tokens' => (int) $row->completion_tokens,
                'total_tokens' => (int) $row->total_tokens,
                'estimated_cost_usd' => round((float) $row->estimated_cost_usd, 6),
            ];
        }

        $series = [];
        $cursor = Carbon::parse($startDate, $timezone)->startOfDay();
        $last = Carbon::parse($endDate, $timezone)->startOfDay();

        while ($cursor->lte($last)) {
            $key = $cursor->toDateString();
            $series[] = $byDay[$key] ?? [
                'date' => $key,
                'messages' => 0,
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
                'total_tokens' => 0,
                'estimated_cost_usd' => 0.0,
            ];
            $cursor->addDay();
        }

        return $series;
    }
}
