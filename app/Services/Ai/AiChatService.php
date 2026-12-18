<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\AiException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class AiChatService
{
    private const CONTEXT_MESSAGE_LIMIT = 40;

    private const MAX_TOOL_ROUNDS = 5;

    public function __construct(
        private readonly AiSettingService $settings,
        private readonly OpenAiClient $openAi,
        private readonly AiToolRegistry $tools,
        private readonly AiGuardrailService $guardrails,
        private readonly AiAuditLogger $audit,
        private readonly AiModerationService $moderation,
        private readonly AiRateLimitService $rateLimits,
        private readonly AiUsageService $usage,
    ) {}

    /**
     * @param  array{per_page?: int|string|null, page?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, AiConversation>
     */
    public function listForUser(User $user, array $filters = []): LengthAwarePaginator
    {
        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 20)));

        return AiConversation::query()
            ->where('user_id', $user->id)
            ->orderByDesc('updated_at')
            ->paginate($perPage);
    }

    public function create(User $user, ?string $title = null): AiConversation
    {
        return AiConversation::query()->create([
            'user_id' => $user->id,
            'title' => $title !== null && trim($title) !== '' ? Str::limit(trim($title), 160) : null,
        ]);
    }

    public function findForUser(User $user, int $conversationId): AiConversation
    {
        /** @var AiConversation|null $conversation */
        $conversation = AiConversation::query()
            ->where('user_id', $user->id)
            ->whereKey($conversationId)
            ->first();

        if ($conversation === null) {
            throw new AiException('Conversation not found.', 404);
        }

        return $conversation;
    }

    /**
     * Latest page first (no beforeId). Older pages use beforeId = oldest loaded message id.
     *
     * @return array{
     *     messages: \Illuminate\Support\Collection<int, AiMessage>,
     *     has_more: bool,
     *     per_page: int
     * }
     */
    public function paginateMessages(AiConversation $conversation, ?int $beforeId = null, int $perPage = 40): array
    {
        $perPage = max(1, min(100, $perPage));

        $query = AiMessage::query()
            ->where('ai_conversation_id', $conversation->id)
            ->orderByDesc('id');

        if ($beforeId !== null && $beforeId > 0) {
            $query->where('id', '<', $beforeId);
        }

        $rows = $query->limit($perPage + 1)->get();
        $hasMore = $rows->count() > $perPage;
        $messages = $rows->take($perPage)->sortBy('id')->values();

        return [
            'messages' => $messages,
            'has_more' => $hasMore,
            'per_page' => $perPage,
        ];
    }

    public function deleteForUser(User $user, AiConversation $conversation): void
    {
        if ($conversation->user_id !== $user->id) {
            throw new AiException('Conversation not found.', 404);
        }

        if (! $user->canAccessStaffApp()) {
            throw new AiException('Forbidden: staff access required.', 403);
        }

        $conversationId = $conversation->id;
        $conversation->delete();

        $this->audit->log($user, 'conversation_deleted', [
            'conversation_id' => $conversationId,
        ]);
    }

    /**
     * @return array{
     *     conversation: AiConversation,
     *     user_message: AiMessage,
     *     assistant_message: AiMessage,
     *     tools_used: list<string>,
     *     guardrails: array{
     *         injection_flagged: bool,
     *         output_redacted: bool,
     *         tools_denied: list<string>,
     *         tools_restricted: bool,
     *         moderation_flagged: bool,
     *         blocked: bool
     *     }
     * }
     */
    public function sendMessage(User $user, AiConversation $conversation, string $content): array
    {
        if ($conversation->user_id !== $user->id) {
            throw new AiException('Conversation not found.', 404);
        }

        if (! $user->canAccessStaffApp()) {
            throw new AiException('Forbidden: staff access required.', 403);
        }

        $content = trim($content);

        if ($content === '') {
            throw new AiException('Message content is required.');
        }

        if (mb_strlen($content) > 4000) {
            throw new AiException('Message must be 4000 characters or fewer.');
        }

        try {
            $this->rateLimits->assertCanSend($user);
        } catch (AiException $e) {
            $this->audit->log($user, 'rate_limited', [
                'conversation_id' => $conversation->id,
                'message' => $e->getMessage(),
            ], $conversation->id);

            throw $e;
        }

        $assessment = $this->moderation->assess($content);
        $injectionFlagged = $assessment['injection_flagged'];
        $toolsRestricted = ! $assessment['tools_allowed'];

        $userMessage = $conversation->messages()->create([
            'role' => AiMessage::ROLE_USER,
            'content' => $content,
        ]);

        if ($conversation->title === null) {
            $conversation->title = Str::limit($content, 80);
            $conversation->save();
        }

        $this->audit->log($user, 'message_sent', [
            'conversation_id' => $conversation->id,
            'message_id' => $userMessage->id,
            'length' => mb_strlen($content),
            'injection_flagged' => $injectionFlagged,
            'tools_restricted' => $toolsRestricted,
            'role' => $user->role?->value ?? (string) $user->role,
        ], $conversation->id);

        if ($injectionFlagged) {
            $this->audit->log($user, 'injection_flagged', [
                'conversation_id' => $conversation->id,
                'message_id' => $userMessage->id,
                'pattern_count' => count($assessment['heuristic_matches']),
                'reasons' => $assessment['reasons'],
                'classifier_flagged' => $assessment['classifier_flagged'],
            ], $conversation->id);
        }

        if ($assessment['moderation_flagged']) {
            $this->audit->log($user, 'moderation_flagged', [
                'conversation_id' => $conversation->id,
                'message_id' => $userMessage->id,
                'reasons' => $assessment['reasons'],
                'blocked' => $assessment['blocked'],
            ], $conversation->id);
        }

        if ($toolsRestricted) {
            $this->audit->log($user, 'tools_restricted', [
                'conversation_id' => $conversation->id,
                'message_id' => $userMessage->id,
                'reasons' => $assessment['reasons'],
            ], $conversation->id);
        }

        if ($assessment['blocked']) {
            $this->audit->log($user, 'message_blocked', [
                'conversation_id' => $conversation->id,
                'message_id' => $userMessage->id,
                'reasons' => $assessment['reasons'],
            ], $conversation->id);

            $assistantMessage = $conversation->messages()->create([
                'role' => AiMessage::ROLE_ASSISTANT,
                'content' => $this->guardrails->blockedUserReply(),
            ]);

            $this->rateLimits->recordUsage($user, null);
            $conversation->touch();
            $conversation->save();

            return [
                'conversation' => $conversation->fresh(['messages']) ?? $conversation,
                'user_message' => $userMessage,
                'assistant_message' => $assistantMessage,
                'tools_used' => [],
                'guardrails' => [
                    'injection_flagged' => $injectionFlagged,
                    'output_redacted' => false,
                    'tools_denied' => [],
                    'tools_restricted' => true,
                    'moderation_flagged' => $assessment['moderation_flagged'],
                    'blocked' => true,
                ],
            ];
        }

        $settings = $this->settings->get();
        $history = $conversation->messages()
            ->orderByDesc('id')
            ->limit(self::CONTEXT_MESSAGE_LIMIT)
            ->get()
            ->sortBy('id')
            ->values();

        /** @var list<array<string, mixed>> $apiMessages */
        $apiMessages = [];

        $system = trim((string) ($settings->system_prompt ?: ''));
        $system .= "\n\n".$this->runtimeContextBlock($user);
        $system .= "\n\n".$this->guardrails->securitySystemAddendum($injectionFlagged, $toolsRestricted);
        $system .= "\n\n## Live data tools\n"
            ."Only the tools provided in this request are authorized for your staff role (RBAC).\n"
            ."Call list_available_tools if unsure which tool to use.\n"
            ."For factual store/ops numbers, call tools before answering.\n"
            ."When the user says today / this week / this month, use dates from the Current time block (or get_current_datetime).\n"
            ."Never invent live values. If a tool returns empty/error/forbidden, say so.\n"
            .'You cannot create/update/delete records from chat.';

        $apiMessages[] = [
            'role' => AiMessage::ROLE_SYSTEM,
            'content' => $system,
        ];

        foreach ($history as $message) {
            if (! in_array($message->role, [AiMessage::ROLE_USER, AiMessage::ROLE_ASSISTANT], true)) {
                continue;
            }

            if ($message->role === AiMessage::ROLE_USER) {
                $apiMessages[] = [
                    'role' => 'user',
                    'content' => $this->guardrails->frameUserMessage($message->content),
                ];
                continue;
            }

            $apiMessages[] = [
                'role' => 'assistant',
                'content' => $message->content,
            ];
        }

        $toolDefinitions = $toolsRestricted ? [] : $this->tools->openAiDefinitionsFor($user);
        $toolsUsed = [];
        $deniedTools = [];
        $finalContent = null;
        $usageTotals = ['prompt_tokens' => 0, 'completion_tokens' => 0, 'total_tokens' => 0];
        $usageModel = $settings->model ?: (string) config('ai.default_model', 'gpt-4o-mini');

        for ($round = 0; $round < self::MAX_TOOL_ROUNDS; $round++) {
            $reply = $this->openAi->chat($apiMessages, 1200, $toolDefinitions);
            $this->accumulateUsage($usageTotals, $reply['usage'] ?? null);
            if (is_string($reply['model'] ?? null) && $reply['model'] !== '') {
                $usageModel = $reply['model'];
            }

            if ($reply['type'] === 'message') {
                $finalContent = $reply['content'];
                break;
            }

            $apiMessages[] = $reply['assistant_message'];

            foreach ($reply['tool_calls'] as $call) {
                if ($toolsRestricted) {
                    $deniedTools[] = $call['name'];
                    $this->audit->log($user, 'tool_denied', [
                        'tool' => $call['name'],
                        'conversation_id' => $conversation->id,
                        'reason' => 'tools_restricted',
                    ], $conversation->id);

                    $apiMessages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $call['id'],
                        'content' => $this->guardrails->frameToolResult($call['name'], [
                            'ok' => false,
                            'error' => 'Tools are disabled for this turn due to moderation screening.',
                        ]),
                    ];
                    continue;
                }

                $executed = $this->tools->execute($call['name'], $call['arguments'], $user);

                if (($executed['denied'] ?? false) === true) {
                    $deniedTools[] = $call['name'];
                    $this->audit->log($user, 'tool_denied', [
                        'tool' => $call['name'],
                        'conversation_id' => $conversation->id,
                    ], $conversation->id);
                } else {
                    $toolsUsed[] = $call['name'];
                    $this->audit->log($user, 'tool_call', [
                        'tool' => $call['name'],
                        'ok' => $executed['ok'],
                        'conversation_id' => $conversation->id,
                        'argument_keys' => array_keys($call['arguments']),
                    ], $conversation->id);
                }

                $apiMessages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $call['id'],
                    'content' => $this->guardrails->frameToolResult($call['name'], $executed['result']),
                ];
            }
        }

        if ($finalContent === null) {
            $closing = $this->openAi->chat($apiMessages, 800, []);
            $this->accumulateUsage($usageTotals, $closing['usage'] ?? null);
            if (is_string($closing['model'] ?? null) && $closing['model'] !== '') {
                $usageModel = $closing['model'];
            }
            $finalContent = $closing['content'] ?? 'I looked up live data but could not finish a clear answer. Try asking with a specific order number or product name.';
        }

        $sanitized = $this->guardrails->sanitizeOutput((string) $finalContent);
        $finalContent = $sanitized['content'];

        if ($sanitized['redacted']) {
            $this->audit->log($user, 'guardrail_redaction', [
                'conversation_id' => $conversation->id,
                'redactions' => $sanitized['redactions'],
            ], $conversation->id);
        }

        $assistantMessage = $conversation->messages()->create([
            'role' => AiMessage::ROLE_ASSISTANT,
            'content' => $finalContent,
        ]);

        $this->rateLimits->recordUsage($user, $usageTotals);
        $this->usage->recordChatTurn(
            $user,
            $conversation->id,
            $assistantMessage->id,
            $usageModel,
            $usageTotals,
        );
        $conversation->touch();
        $conversation->save();

        return [
            'conversation' => $conversation->fresh(['messages']) ?? $conversation,
            'user_message' => $userMessage,
            'assistant_message' => $assistantMessage,
            'tools_used' => array_values(array_unique($toolsUsed)),
            'guardrails' => [
                'injection_flagged' => $injectionFlagged,
                'output_redacted' => $sanitized['redacted'],
                'tools_denied' => array_values(array_unique($deniedTools)),
                'tools_restricted' => $toolsRestricted,
                'moderation_flagged' => $assessment['moderation_flagged'],
                'blocked' => false,
            ],
        ];
    }

    private function runtimeContextBlock(User $user): string
    {
        $timezone = $this->opsTimezone();
        $now = Carbon::now($timezone);
        $role = $user->role?->value ?? (string) $user->role;

        return "## Current time (authoritative — from Lamzya server)\n"
            ."- Timezone: {$timezone}\n"
            .'- Today\'s date: '.$now->toDateString()." ({$now->format('l')})\n"
            .'- Now: '.$now->toIso8601String()."\n"
            .'- Human: '.$now->format('l, F j, Y g:i A T')."\n"
            ."- Staff role: {$role}\n"
            .'- For “today” analytics/dashboard tools use start_date='.$now->toDateString()
            .' and end_date='.$now->toDateString().".\n"
            .'- For “this week” use start_date='.$now->copy()->startOfWeek()->toDateString()
            .' through end_date='.$now->toDateString().".\n"
            .'- For “this month” use start_date='.$now->copy()->startOfMonth()->toDateString()
            .' through end_date='.$now->toDateString().".\n"
            .'- Never answer date/time from model memory; use this block or get_current_datetime.';
    }

    private function opsTimezone(): string
    {
        return (string) config('ai.timezone', config('app.timezone', 'UTC'));
    }

    /**
     * @param  array{prompt_tokens: int, completion_tokens: int, total_tokens: int}  $totals
     * @param  array<string, mixed>|null  $usage
     */
    private function accumulateUsage(array &$totals, ?array $usage): void
    {
        if ($usage === null) {
            return;
        }

        $totals['prompt_tokens'] += (int) ($usage['prompt_tokens'] ?? 0);
        $totals['completion_tokens'] += (int) ($usage['completion_tokens'] ?? 0);
        $totals['total_tokens'] += (int) ($usage['total_tokens'] ?? 0);
    }
}
