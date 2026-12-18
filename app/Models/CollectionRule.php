<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CollectionRuleColumn;
use App\Enums\CollectionRuleOperator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CollectionRule extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'collection_id',
        'column',
        'operator',
        'value',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'column' => CollectionRuleColumn::class,
            'operator' => CollectionRuleOperator::class,
            'sort_order' => 'integer',
        ];
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }
}
