<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmailMarketingState;
use App\Models\Concerns\HasAppLogs;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Customer extends Authenticatable
{
    /** @use HasFactory<CustomerFactory> */
    use HasApiTokens;

    use HasAppLogs;
    use HasFactory;
    use Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'email_verified_at',
        'email_marketing_state',
        'phone',
        'image_url',
        'tags',
        'default_address_id',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'email_marketing_state' => 'not_subscribed',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'email_verified_at' => 'datetime',
            'email_marketing_state' => EmailMarketingState::class,
            'tags' => 'array',
            'default_address_id' => 'integer',
        ];
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function defaultAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerAddress::class, 'default_address_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    public function segments(): BelongsToMany
    {
        return $this->belongsToMany(CustomerSegment::class, 'customer_segment_customer')
            ->withTimestamps();
    }

    protected function displayName(): Attribute
    {
        return Attribute::get(function (): string {
            $name = trim(implode(' ', array_filter([
                $this->first_name,
                $this->last_name,
            ])));

            if ($name !== '') {
                return $name;
            }

            if (filled($this->email)) {
                return (string) $this->email;
            }

            if (filled($this->phone)) {
                return (string) $this->phone;
            }

            return 'Customer #'.$this->id;
        });
    }
}
