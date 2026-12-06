<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\AppLogType;
use App\Models\AppLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

class AppLogService
{
    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function write(
        Model $subject,
        AppLogType $type,
        string $title,
        ?string $description = null,
        ?User $actor = null,
        ?array $meta = null,
    ): ?AppLog {
        try {
            $actor ??= Auth::user();

            return AppLog::query()->create([
                'loggable_type' => $subject->getMorphClass(),
                'loggable_id' => $subject->getKey(),
                'type' => $type->value,
                'title' => $title,
                'description' => filled($description) ? $description : null,
                'created_by' => $actor?->id,
                'meta' => $meta,
            ]);
        } catch (Throwable $e) {
            Log::warning('Failed to write app log.', [
                'type' => $type->value,
                'title' => $title,
                'subject_type' => $subject::class,
                'subject_id' => $subject->getKey(),
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function info(
        Model $subject,
        string $title,
        ?string $description = null,
        ?User $actor = null,
        ?array $meta = null,
    ): ?AppLog {
        return $this->write($subject, AppLogType::Info, $title, $description, $actor, $meta);
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function warning(
        Model $subject,
        string $title,
        ?string $description = null,
        ?User $actor = null,
        ?array $meta = null,
    ): ?AppLog {
        return $this->write($subject, AppLogType::Warning, $title, $description, $actor, $meta);
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function error(
        Model $subject,
        string $title,
        ?string $description = null,
        ?User $actor = null,
        ?array $meta = null,
    ): ?AppLog {
        return $this->write($subject, AppLogType::Error, $title, $description, $actor, $meta);
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function comment(
        Model $subject,
        string $description,
        ?User $actor = null,
        ?array $meta = null,
    ): ?AppLog {
        return $this->write(
            $subject,
            AppLogType::Comment,
            'Comment',
            $description,
            $actor,
            $meta,
        );
    }
}
