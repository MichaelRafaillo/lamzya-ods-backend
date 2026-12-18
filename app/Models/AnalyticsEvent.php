<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AnalyticsEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsEvent extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'occurred_at',
        'visitor_id',
        'session_id',
        'device_type',
        'event',
        'path',
        'product_id',
        'variant_id',
        'cart_token',
        'customer_id',
        'order_id',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'event' => AnalyticsEventType::class,
            'product_id' => 'integer',
            'variant_id' => 'integer',
            'customer_id' => 'integer',
            'order_id' => 'integer',
            'meta' => 'array',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
