<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesChannels;

use Illuminate\Foundation\Http\FormRequest;

class PublishProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'exists:products,id'],
        ];
    }
}
