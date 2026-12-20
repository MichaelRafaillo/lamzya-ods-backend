<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesChannels;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCredentialRequest extends FormRequest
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
            'app_id' => ['nullable', 'string', 'max:500'],
            'app_secret' => ['nullable', 'string', 'max:500'],
        ];
    }
}
