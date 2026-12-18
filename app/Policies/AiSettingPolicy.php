<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AiSetting;
use App\Models\User;

class AiSettingPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isAdministrator();
    }

    public function view(User $actor, AiSetting $aiSetting): bool
    {
        return $actor->isAdministrator();
    }

    public function update(User $actor, AiSetting $aiSetting): bool
    {
        return $actor->isAdministrator();
    }

    public function test(User $actor, AiSetting $aiSetting): bool
    {
        return $actor->isAdministrator();
    }
}
