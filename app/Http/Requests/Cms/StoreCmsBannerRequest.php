<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Models\CmsBanner;
use Illuminate\Foundation\Http\FormRequest;

class StoreCmsBannerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CmsBanner::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'placement' => ['sometimes', 'string', 'max:100', 'alpha_dash'],
            'image' => ['required_without:image_path', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:6144'],
            'image_path' => ['required_without:image', 'string', 'max:500'],
            'mobile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:6144'],
            'mobile_image_path' => ['nullable', 'string', 'max:500'],
            'cta_label' => ['nullable', 'string', 'max:120'],
            'cta_url' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ];
    }
}
