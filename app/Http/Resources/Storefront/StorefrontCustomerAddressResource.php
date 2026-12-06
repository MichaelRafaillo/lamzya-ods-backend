<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Models\CustomerAddress;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CustomerAddress
 */
class StorefrontCustomerAddressResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'company' => $this->company,
            'address1' => $this->address1,
            'address2' => $this->address2,
            'city' => $this->city,
            'province' => $this->province,
            'zip' => $this->zip,
            'territory_code' => $this->territory_code,
            'zone_code' => $this->zone_code,
            'country' => $this->country,
            'phone_number' => $this->phone_number,
            'is_default' => $this->is_default,
        ];
    }
}
