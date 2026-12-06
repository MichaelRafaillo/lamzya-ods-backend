<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Models\Cart;
use App\Services\Cart\CartService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StorefrontCartResource extends JsonResource
{
    public function __construct(?Cart $resource)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var CartService $cartService */
        $cartService = app(CartService::class);

        return $cartService->present($this->resource);
    }
}
