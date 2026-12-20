<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesChannelProductOverride extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'connection_id',
        'product_id',
        'title',
        'description',
        'brand',
        'extra',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'extra' => 'array',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(SalesChannelConnection::class, 'connection_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
