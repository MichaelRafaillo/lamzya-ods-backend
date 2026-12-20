<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesChannels;

use Illuminate\Foundation\Http\FormRequest;

class SelectAssetsRequest extends FormRequest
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
            'selections' => ['required', 'array'],
            'selections.catalog' => ['nullable', 'string', 'max:100'],
            'selections.pixel' => ['nullable', 'string', 'max:100'],
            'selections.page' => ['nullable', 'string', 'max:100'],
            'selections.ad_account' => ['nullable', 'string', 'max:100'],
            'selections.merchant_account' => ['nullable', 'string', 'max:100'],
            'selections.business' => ['nullable', 'string', 'max:100'],
        ];
    }
}
