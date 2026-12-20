<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AiConversation;
use App\Models\User;

class AiConversationPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('ai.chat.use');
    }

    public function view(User $actor, AiConversation $conversation): bool
    {
        return $actor->can('ai.chat.use') && $conversation->user_id === $actor->id;
    }

    public function create(User $actor): bool
    {
        return $actor->can('ai.chat.use');
    }

    public function update(User $actor, AiConversation $conversation): bool
    {
        return $actor->can('ai.chat.use') && $conversation->user_id === $actor->id;
    }

    public function delete(User $actor, AiConversation $conversation): bool
    {
        return $actor->can('ai.chat.use') && $conversation->user_id === $actor->id;
    }

    public function sendMessage(User $actor, AiConversation $conversation): bool
    {
        return $actor->can('ai.chat.use') && $conversation->user_id === $actor->id;
    }
}
