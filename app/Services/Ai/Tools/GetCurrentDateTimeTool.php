<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\User;
use Carbon\Carbon;

class GetCurrentDateTimeTool implements AiTool
{
    public function name(): string
    {
        return 'get_current_datetime';
    }

    public function description(): string
    {
        return 'Get the authoritative current date and time from the Lamzya ops timezone (default Africa/Cairo). Use this for any question about today, now, this week, or when filling date filters for other tools.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => (object) [],
            'additionalProperties' => false,
        ];
    }

    public function execute(User $actor, array $arguments): array
    {
        $timezone = (string) config('ai.timezone', config('app.timezone', 'UTC'));
        $now = Carbon::now($timezone);

        return [
            'timezone' => $timezone,
            'iso8601' => $now->toIso8601String(),
            'date' => $now->toDateString(),
            'time' => $now->format('H:i:s'),
            'day_of_week' => $now->format('l'),
            'human' => $now->format('l, F j, Y g:i A T'),
        ];
    }
}
