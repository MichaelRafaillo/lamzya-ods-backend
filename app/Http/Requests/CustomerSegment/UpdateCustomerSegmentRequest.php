<?php

declare(strict_types=1);

namespace App\Http\Requests\CustomerSegment;

use App\Models\CustomerSegment;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerSegmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var CustomerSegment $segment */
        $segment = $this->route('customer_segment');

        return $this->user()?->can('update', $segment) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'query_text' => ['sometimes', 'required', 'string', 'max:10000'],
            'show_columns' => ['sometimes', 'array'],
            'show_columns.*' => ['string', 'max:100'],
        ];
    }
}
