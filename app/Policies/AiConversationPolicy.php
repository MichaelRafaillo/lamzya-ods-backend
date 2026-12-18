<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AiConversation;
use App\Models\User;

class AiConversationPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAccessStaffApp();
    }

    public function view(User $actor, AiConversation $conversation): bool
    {
        return $actor->canAccessStaffApp() && $conversation->user_id === $actor->id;
    }

    public function create(User $actor): bool
    {
        return $actor->canAccessStaffApp();
    }

    public function sendMessage(User $actor, AiConversation $conversation): bool
    {
        return $actor->canAccessStaffApp() && $conversation->user_id === $actor->id;
    }

    public function delete(User $actor, AiConversation $conversation): bool
    {
        return $actor->canAccessStaffApp() && $conversation->user_id === $actor->id;
    }
}
