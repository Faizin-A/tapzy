<?php

namespace App\Http\Requests\Admin\Subscription;

use Illuminate\Foundation\Http\FormRequest;

class StorePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'super_admin';
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'unique:subscription_plans,code'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'billing_period' => ['sometimes', 'in:monthly,yearly'],
            'price_amount' => ['sometimes', 'numeric', 'min:0'],
            'price_monthly' => ['required', 'numeric', 'min:1'],
            'price_yearly' => ['required', 'numeric', 'min:1'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'limits' => ['sometimes', 'array'],
            'limits.*' => ['required', 'array'],
            'limits.*.limit_key' => ['required_with:limits', 'string', 'max:80', 'distinct:ignore_case'],
            'limits.*.limit_value' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'limits.*.limit_key.distinct' => 'Limit key tidak boleh duplikat dalam satu paket.',
        ];
    }
}
