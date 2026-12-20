<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', \App\Models\User::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $activeRoles = Role::query()
            ->where('guard_name', 'web')
            ->where('is_active', true)
            ->pluck('name')
            ->all();

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role' => ['required_without:roles', 'string', Rule::in($activeRoles)],
            'roles' => ['required_without:role', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($activeRoles)],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
