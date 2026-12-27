<?php

namespace App\Http\Requests\Admin\Subscription;

use App\Models\SubscriptionPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'super_admin';
    }

    public function rules(): array
    {
        $plan = $this->route('plan');
        $planId = $plan instanceof SubscriptionPlan ? $plan->id : $plan;

        return [
            'code' => ['sometimes', 'string', 'max:50', Rule::unique('subscription_plans', 'code')->ignore($planId)],
            'name' => ['sometimes', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'billing_period' => ['sometimes', 'in:monthly,yearly'],
            'price_amount' => ['sometimes', 'numeric', 'min:0'],
            'price_monthly' => ['sometimes', 'numeric', 'min:1'],
            'price_yearly' => ['sometimes', 'numeric', 'min:1'],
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
