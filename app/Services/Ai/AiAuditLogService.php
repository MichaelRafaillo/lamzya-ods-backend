<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiAuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class AiAuditLogService
{
    /**
     * @param  array{
     *     event?: string|null,
     *     user_id?: int|string|null,
     *     search?: string|null,
     *     per_page?: int|string|null,
     *     page?: int|string|null
     * }  $filters
     * @return LengthAwarePaginator<int, AiAuditLog>
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));

        $query = AiAuditLog::query()
            ->with(['user:id,name,username,email,role'])
            ->orderByDesc('id');

        $event = isset($filters['event']) ? trim((string) $filters['event']) : '';
        if ($event !== '') {
            $query->where('event', $event);
        }

        $userId = isset($filters['user_id']) ? (int) $filters['user_id'] : 0;
        if ($userId > 0) {
            $query->where('user_id', $userId);
        }

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($inner) use ($like, $search): void {
                $inner->where('event', 'like', $like)
                    ->orWhere('meta', 'like', $like);

                if (ctype_digit($search)) {
                    $inner->orWhere('ai_conversation_id', (int) $search)
                        ->orWhere('user_id', (int) $search)
                        ->orWhere('id', (int) $search);
                }
            });
        }

        return $query->paginate($perPage);
    }

    /**
     * @return list<string>
     */
    public function knownEvents(): array
    {
        return [
            'message_sent',
            'message_blocked',
            'injection_flagged',
            'moderation_flagged',
            'tools_restricted',
            'tool_call',
            'tool_denied',
            'guardrail_redaction',
            'rate_limited',
            'conversation_deleted',
        ];
    }
}
