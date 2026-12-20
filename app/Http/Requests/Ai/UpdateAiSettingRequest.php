<?php

declare(strict_types=1);

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAiSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('ai.settings.manage') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'api_key' => ['nullable', 'string', 'max:500'],
            'admin_api_key' => ['nullable', 'string', 'max:500'],
            'model' => ['sometimes', 'required', 'string', 'max:80'],
            'is_enabled' => ['sometimes', 'boolean'],
            'system_prompt' => ['nullable', 'string', 'max:8000'],
        ];
    }
}
