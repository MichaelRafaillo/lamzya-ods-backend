<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CheckoutEmailStatus;
use App\Enums\CheckoutRecoveryStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cart extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'token',
        'customer_id',
        'discount_code',
        'email',
        'phone',
        'first_name',
        'last_name',
        'shipping_address',
        'shipping_rate_id',
        'customer_note',
        'admin_note',
        'abandoned_at',
        'recovery_status',
        'email_status',
        'recovery_email_sent_at',
        'completed_order_id',
        'expires_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'recovery_status' => 'not_recovered',
        'email_status' => 'not_sent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'shipping_address' => 'array',
            'shipping_rate_id' => 'integer',
            'abandoned_at' => 'datetime',
            'recovery_status' => CheckoutRecoveryStatus::class,
            'email_status' => CheckoutEmailStatus::class,
            'recovery_email_sent_at' => 'datetime',
            'completed_order_id' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function shippingRate(): BelongsTo
    {
        return $this->belongsTo(ShippingRate::class);
    }

    public function completedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'completed_order_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function hasContact(): bool
    {
        return filled($this->email) || filled($this->phone);
    }

    public function displayName(): string
    {
        $name = trim(implode(' ', array_filter([(string) $this->first_name, (string) $this->last_name])));

        if ($name !== '') {
            return $name;
        }

        if (filled($this->email)) {
            return (string) $this->email;
        }

        if (filled($this->phone)) {
            return (string) $this->phone;
        }

        return 'Guest';
    }

    public function regionLabel(): ?string
    {
        $address = $this->shipping_address ?? [];
        $city = isset($address['city']) ? trim((string) $address['city']) : '';
        $territory = isset($address['territory_code']) ? trim((string) $address['territory_code']) : '';

        if ($city !== '' && $territory !== '') {
            return $city.', '.$territory;
        }

        if ($city !== '') {
            return $city;
        }

        if ($territory !== '') {
            return $territory === 'EG' ? 'Egypt' : $territory;
        }

        return null;
    }

    /**
     * Incomplete abandoned checkouts: contact captured, still has items, not recovered.
     *
     * @param  Builder<Cart>  $query
     * @return Builder<Cart>
     */
    public function scopeAbandonedIncomplete(Builder $query): Builder
    {
        return $query
            ->where(function (Builder $inner): void {
                $inner->whereNotNull('email')->where('email', '!=', '')
                    ->orWhere(function (Builder $phone): void {
                        $phone->whereNotNull('phone')->where('phone', '!=', '');
                    });
            })
            ->where('recovery_status', CheckoutRecoveryStatus::NotRecovered)
            ->whereNull('completed_order_id')
            ->whereHas('items');
    }
}
