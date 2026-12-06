<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CmsPageStatus;
use App\Models\Concerns\HasAppLogs;
use Illuminate\Database\Eloquent\Model;

class CmsPage extends Model
{
    use HasAppLogs;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'slug',
        'body',
        'blocks',
        'meta_title',
        'meta_description',
        'status',
        'published_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'blocks' => 'array',
            'status' => CmsPageStatus::class,
            'published_at' => 'datetime',
        ];
    }
}
