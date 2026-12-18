<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Enums\CmsPageStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCmsPageRequest extends FormRequest
{
    use ValidatesCmsSections;

    public function authorize(): bool
    {
        $page = $this->route('cms_page');

        return $page && ($this->user()?->can('update', $page) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $pageId = $this->route('cms_page')?->id;

        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('cms_pages', 'slug')->ignore($pageId)],
            'body' => ['nullable', 'string'],
            'blocks' => ['nullable', 'array'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', Rule::enum(CmsPageStatus::class)],
            'published_at' => ['nullable', 'date'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => $this->validateCmsSections($v));
    }
}
