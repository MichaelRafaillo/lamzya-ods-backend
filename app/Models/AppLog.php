<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppLogType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AppLog extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'loggable_type',
        'loggable_id',
        'type',
        'title',
        'description',
        'created_by',
        'meta',
        'created_at',
        'updated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'loggable_id' => 'integer',
            'created_by' => 'integer',
            'type' => AppLogType::class,
            'meta' => 'array',
        ];
    }

    public function loggable(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeVisibleToUsers($query)
    {
        return $query->where('type', '!=', AppLogType::Error->value);
    }
}
