<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'shopify_gid' => $this->shopify_gid,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'display_name' => $this->display_name,
            'email' => $this->email,
            'email_marketing_state' => $this->email_marketing_state?->value,
            'email_marketing_state_label' => $this->email_marketing_state?->label(),
            'phone' => $this->phone,
            'image_url' => $this->image_url,
            'tags' => $this->tags ?? [],
            'default_address_id' => $this->default_address_id,
            'default_address' => new CustomerAddressResource($this->whenLoaded('defaultAddress')),
            'addresses' => CustomerAddressResource::collection($this->whenLoaded('addresses')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
