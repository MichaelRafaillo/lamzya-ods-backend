<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Enums\AppLogType;
use App\Models\AppLog;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasAppLogs
{
    public function appLogs(): MorphMany
    {
        return $this->morphMany(AppLog::class, 'loggable')->latest();
    }

    public function visibleAppLogs(): MorphMany
    {
        return $this->appLogs()->where('type', '!=', AppLogType::Error->value);
    }
}
