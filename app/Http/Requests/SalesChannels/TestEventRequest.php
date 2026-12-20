<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesChannels;

use Illuminate\Foundation\Http\FormRequest;

class TestEventRequest extends FormRequest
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
            'event_name' => ['nullable', 'string', 'max:100'],
            'test_code' => ['nullable', 'string', 'max:100'],
        ];
    }
}
