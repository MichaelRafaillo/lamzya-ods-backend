<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CustomerSegment */
class CustomerSegmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'query_text' => $this->query_text,
            'show_columns' => $this->show_columns ?? [],
            'is_system' => (bool) $this->is_system,
            'customers_count' => $this->when(isset($this->customers_count), (int) $this->customers_count),
            'percent_of_customers' => $this->when(
                $this->percent_of_customers !== null,
                fn () => (float) $this->percent_of_customers,
            ),
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
