<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiSetting extends Model
{
    public const SINGLETON_ID = 1;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'api_key',
        'admin_api_key',
        'model',
        'is_enabled',
        'system_prompt',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'admin_api_key' => 'encrypted',
            'is_enabled' => 'boolean',
        ];
    }

    public function hasApiKey(): bool
    {
        return filled($this->api_key);
    }

    public function hasAdminApiKey(): bool
    {
        return filled($this->admin_api_key) || filled(config('ai.openai_admin_api_key'));
    }

    public function maskedApiKey(): ?string
    {
        return $this->maskSecret($this->api_key);
    }

    public function maskedAdminApiKey(): ?string
    {
        if (filled(config('ai.openai_admin_api_key'))) {
            return $this->maskSecret((string) config('ai.openai_admin_api_key'));
        }

        return $this->maskSecret($this->admin_api_key);
    }

    private function maskSecret(mixed $key): ?string
    {
        if (! is_string($key) || $key === '') {
            return null;
        }

        $length = strlen($key);

        if ($length <= 8) {
            return str_repeat('*', $length);
        }

        // Fixed-length mask so long project keys never blow up admin UI layouts.
        $prefixLength = str_starts_with($key, 'sk-') ? 3 : min(4, $length - 4);

        return substr($key, 0, $prefixLength).str_repeat('*', 12).substr($key, -4);
    }
}
