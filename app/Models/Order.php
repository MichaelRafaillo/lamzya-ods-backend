<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderFeedbackStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderShipmentMethod;
use App\Enums\OrderStatus;
use App\Enums\OrderStockState;
use App\Models\Concerns\HasAppLogs;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasAppLogs;

    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'number',
        'guest_token',
        'name',
        'shopify_gid',
        'shopify_order_number',
        'shopify_ordered_at',
        'customer_id',
        'customer_snapshot',
        'shipping_address_snapshot',
        'shipping_rate_snapshot',
        'subtotal_price',
        'total_discounts',
        'discount_code',
        'total_shipping',
        'total_tax',
        'total_price',
        'status',
        'delivery_date',
        'shipment_method',
        'driver_user_id',
        'bosta_delivery_id',
        'bosta_tracking_number',
        'payment_method',
        'is_paid',
        'bosta_cod_collected',
        'feedback_status',
        'feedback_note',
        'note',
        'packaging_note',
        'shipment_note',
        'tags',
        'inventory_id',
        'stock_state',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'new',
        'stock_state' => 'none',
        'is_paid' => false,
        'subtotal_price' => 0,
        'total_discounts' => 0,
        'total_shipping' => 0,
        'total_tax' => 0,
        'total_price' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'customer_id' => 'integer',
            'driver_user_id' => 'integer',
            'inventory_id' => 'integer',
            'customer_snapshot' => 'array',
            'shipping_address_snapshot' => 'array',
            'shipping_rate_snapshot' => 'array',
            'tags' => 'array',
            'subtotal_price' => 'decimal:2',
            'total_discounts' => 'decimal:2',
            'total_shipping' => 'decimal:2',
            'total_tax' => 'decimal:2',
            'total_price' => 'decimal:2',
            'status' => OrderStatus::class,
            'stock_state' => OrderStockState::class,
            'delivery_date' => 'date',
            'shopify_ordered_at' => 'datetime',
            'shipment_method' => OrderShipmentMethod::class,
            'payment_method' => OrderPaymentMethod::class,
            'feedback_status' => OrderFeedbackStatus::class,
            'is_paid' => 'boolean',
            'bosta_cod_collected' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_user_id');
    }

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Primary customer-facing identifier: Shopify order number when present.
     */
    public function displayLabel(): string
    {
        if (filled($this->shopify_order_number)) {
            $number = ltrim((string) $this->shopify_order_number, '#');

            return '#'.$number;
        }

        if (filled($this->name)) {
            return (string) $this->name;
        }

        return 'Order '.$this->id;
    }

    /**
     * Fulfillment assignment is complete when shipment is set,
     * and in-house deliveries also have a driver.
     */
    public function isAssignmentComplete(): bool
    {
        if ($this->shipment_method === null) {
            return false;
        }

        if ($this->shipment_method === OrderShipmentMethod::InHouse) {
            return filled($this->driver_user_id);
        }

        return true;
    }
}
