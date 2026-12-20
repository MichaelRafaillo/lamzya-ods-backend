<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AiSetting;
use App\Models\User;

class AiSettingPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('ai.settings.manage');
    }

    public function view(User $actor, AiSetting $aiSetting): bool
    {
        return $actor->can('ai.settings.manage');
    }

    public function create(User $actor): bool
    {
        return $actor->can('ai.settings.manage');
    }

    public function update(User $actor, ?AiSetting $aiSetting = null): bool
    {
        return $actor->can('ai.settings.manage');
    }
}
