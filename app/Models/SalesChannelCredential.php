<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesChannelCredential extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'connection_id',
        'app_id',
        'app_secret',
        'access_token',
        'refresh_token',
        'extra',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'app_secret',
        'access_token',
        'refresh_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'app_id' => 'encrypted',
            'app_secret' => 'encrypted',
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'extra' => 'encrypted:array',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(SalesChannelConnection::class, 'connection_id');
    }

    public function hasAppCredentials(): bool
    {
        return filled($this->app_id) && filled($this->app_secret);
    }

    public function hasAccessToken(): bool
    {
        return filled($this->access_token);
    }

    public function maskedAppId(): ?string
    {
        return $this->mask($this->app_id);
    }

    public function maskedAppSecret(): ?string
    {
        return $this->mask($this->app_secret);
    }

    private function mask(?string $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $length = strlen($value);
        if ($length <= 6) {
            return str_repeat('*', $length);
        }

        return substr($value, 0, 3).str_repeat('*', 10).substr($value, -3);
    }
}
