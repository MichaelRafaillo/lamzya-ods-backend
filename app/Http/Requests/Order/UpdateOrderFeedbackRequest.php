<?php

declare(strict_types=1);

namespace App\Http\Requests\Order;

use App\Enums\OrderFeedbackStatus;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Order $order */
        $order = $this->route('order');

        return $this->user()?->can('update', $order) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'feedback_status' => ['required', Rule::enum(OrderFeedbackStatus::class)],
            'feedback_note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
