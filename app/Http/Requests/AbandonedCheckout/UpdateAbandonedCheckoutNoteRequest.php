<?php

declare(strict_types=1);

namespace App\Http\Requests\AbandonedCheckout;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAbandonedCheckoutNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canManageOrders() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'admin_note' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
