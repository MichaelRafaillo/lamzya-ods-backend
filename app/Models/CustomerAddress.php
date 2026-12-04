<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'customer_id',
        'shopify_gid',
        'first_name',
        'last_name',
        'company',
        'address1',
        'address2',
        'city',
        'province',
        'zip',
        'territory_code',
        'zone_code',
        'country',
        'phone_number',
        'is_default',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_default' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'is_default' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    protected function name(): Attribute
    {
        return Attribute::get(function (): ?string {
            $name = trim(implode(' ', array_filter([
                $this->first_name,
                $this->last_name,
            ])));

            return $name !== '' ? $name : null;
        });
    }

    protected function formattedArea(): Attribute
    {
        return Attribute::get(function (): ?string {
            $parts = array_filter([
                $this->city,
                $this->province,
                $this->country,
            ]);

            if ($parts === []) {
                return null;
            }

            return implode(', ', $parts);
        });
    }
}
