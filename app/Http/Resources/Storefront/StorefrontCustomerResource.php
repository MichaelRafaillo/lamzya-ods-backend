<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Enums\EmailMarketingState;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class StorefrontCustomerResource extends JsonResource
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
            'display_name' => $this->display_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'accepts_marketing' => $this->email_marketing_state === EmailMarketingState::Subscribed,
            'default_address_id' => $this->default_address_id,
            'default_address' => $this->relationLoaded('defaultAddress') && $this->defaultAddress
                ? new StorefrontCustomerAddressResource($this->defaultAddress)
                : null,
            'addresses' => $this->relationLoaded('addresses')
                ? StorefrontCustomerAddressResource::collection($this->addresses)
                : [],
        ];
    }
}
