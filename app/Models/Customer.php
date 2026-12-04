<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmailMarketingState;
use App\Models\Concerns\HasAppLogs;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    /** @use HasFactory<\Database\Factories\CustomerFactory> */
    use HasAppLogs;
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'shopify_gid',
        'first_name',
        'last_name',
        'email',
        'email_marketing_state',
        'phone',
        'image_url',
        'tags',
        'default_address_id',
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
