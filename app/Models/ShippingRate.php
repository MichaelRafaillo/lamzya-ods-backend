<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderShipmentMethod;
use App\Models\Concerns\HasAppLogs;
use Illuminate\Database\Eloquent\Model;

class ShippingRate extends Model
{
    use HasAppLogs;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'code',
        'territory_code',
        'zone_codes',
        'shipment_method',
        'price',
        'free_shipping_threshold',
        'estimated_days_min',
        'estimated_days_max',
        'sort_order',
        'is_active',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'territory_code' => 'EG',
        'price' => 0,
        'sort_order' => 0,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'zone_codes' => 'array',
            'shipment_method' => OrderShipmentMethod::class,
            'price' => 'decimal:2',
            'free_shipping_threshold' => 'decimal:2',
            'estimated_days_min' => 'integer',
            'estimated_days_max' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
