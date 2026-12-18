<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Exceptions\AiException;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class AiRateLimitService
{
    public function assertCanSend(User $user): void
    {
        $messagesPerDay = max(1, (int) config('ai.rate_limits.messages_per_day', 100));
        $tokensPerDay = max(1, (int) config('ai.rate_limits.tokens_per_day', 200000));

        $messageKey = $this->messageKey($user);

        if (RateLimiter::tooManyAttempts($messageKey, $messagesPerDay)) {
            $seconds = RateLimiter::availableIn($messageKey);

            throw new AiException(
                'Daily Zyra message limit reached ('.$messagesPerDay.'/day). Try again in '.$this->humanSeconds($seconds).'.',
                429,
            );
        }

        $tokensUsed = (int) Cache::get($this->tokenKey($user), 0);
        if ($tokensUsed >= $tokensPerDay) {
            throw new AiException(
                'Daily Zyra token budget reached ('.$tokensPerDay.'/day). Try again after midnight ('.$this->timezone().').',
                429,
            );
        }
    }

    /**
     * @param  array<string, mixed>|null  $usage
     */
    public function recordUsage(User $user, ?array $usage = null): void
    {
        $decay = $this->secondsUntilEndOfDay();

        RateLimiter::hit($this->messageKey($user), $decay);

        $totalTokens = (int) ($usage['total_tokens'] ?? 0);
        if ($totalTokens <= 0) {
            return;
        }

        $tokenKey = $this->tokenKey($user);
        if (! Cache::has($tokenKey)) {
            Cache::put($tokenKey, $totalTokens, $decay);
        } else {
            Cache::increment($tokenKey, $totalTokens);
        }
    }

    /**
     * @return array{messages_per_day: int, messages_used: int, messages_remaining: int, tokens_per_day: int, tokens_used: int, tokens_remaining: int}
     */
    public function snapshot(User $user): array
    {
        $messagesPerDay = max(1, (int) config('ai.rate_limits.messages_per_day', 100));
        $tokensPerDay = max(1, (int) config('ai.rate_limits.tokens_per_day', 200000));

        $messagesUsed = (int) RateLimiter::attempts($this->messageKey($user));
        $tokensUsed = (int) Cache::get($this->tokenKey($user), 0);

        return [
            'messages_per_day' => $messagesPerDay,
            'messages_used' => $messagesUsed,
            'messages_remaining' => max(0, $messagesPerDay - $messagesUsed),
            'tokens_per_day' => $tokensPerDay,
            'tokens_used' => $tokensUsed,
            'tokens_remaining' => max(0, $tokensPerDay - $tokensUsed),
        ];
    }

    private function messageKey(User $user): string
    {
        return 'ai-chat-day-messages:'.$user->id;
    }

    private function tokenKey(User $user): string
    {
        return 'ai-chat-day-tokens:'.$user->id;
    }

    private function timezone(): string
    {
        return (string) config('ai.timezone', config('app.timezone', 'UTC'));
    }

    private function secondsUntilEndOfDay(): int
    {
        $now = now($this->timezone());
        $end = $now->copy()->endOfDay();

        return max(60, (int) $now->diffInSeconds($end));
    }

    private function humanSeconds(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.' seconds';
        }

        $minutes = (int) ceil($seconds / 60);
        if ($minutes < 60) {
            return $minutes.' minute'.($minutes === 1 ? '' : 's');
        }

        $hours = (int) ceil($minutes / 60);

        return $hours.' hour'.($hours === 1 ? '' : 's');
    }
}
