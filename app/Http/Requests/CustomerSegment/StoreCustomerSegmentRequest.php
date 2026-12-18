<?php

declare(strict_types=1);

namespace App\Http\Requests\CustomerSegment;

use App\Models\CustomerSegment;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerSegmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CustomerSegment::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'query_text' => ['required', 'string', 'max:10000'],
            'show_columns' => ['sometimes', 'array'],
            'show_columns.*' => ['string', 'max:100'],
        ];
    }
}
