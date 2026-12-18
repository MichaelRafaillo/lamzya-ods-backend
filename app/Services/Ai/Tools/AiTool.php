<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\User;

interface AiTool
{
    public function name(): string;

    public function description(): string;

    /**
     * JSON Schema object for OpenAI function parameters.
     *
     * @return array<string, mixed>
     */
    public function parametersSchema(): array;

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function execute(User $actor, array $arguments): array;
}
