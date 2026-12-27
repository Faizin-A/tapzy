<?php

namespace App\Http\Requests\Admin\Subscription;

use Illuminate\Foundation\Http\FormRequest;

class ExtendSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'super_admin';
    }

    public function rules(): array
    {
        return ['days' => ['required', 'integer', 'min:1', 'max:3650'], 'reason' => ['nullable', 'string', 'max:255']];
    }
}
