<?php

declare(strict_types=1);

namespace App\Services\Ai\Tools;

use App\Models\User;

/**
 * Lightweight discovery helper so the model (and staff) know what live domains exist.
 * Registry injects the catalog at runtime via setter to avoid circular DI.
 */
class ListAvailableToolsTool implements AiTool
{
    /** @var list<array{name: string, description: string}> */
    private array $catalog = [];

    /**
     * @param  list<array{name: string, description: string}>  $catalog
     */
    public function setCatalog(array $catalog): void
    {
        $this->catalog = $catalog;
    }

    public function name(): string
    {
        return 'list_available_tools';
    }

    public function description(): string
    {
        return 'List all live admin data tools Zyra can call (orders, analytics, catalog, inventory, etc.).';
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
        return [
            'tools' => $this->catalog,
            'note' => 'Use these tools for live dashboard facts. You cannot mutate data from chat.',
        ];
    }
}
