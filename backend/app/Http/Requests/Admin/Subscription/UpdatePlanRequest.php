<?php
namespace App\Http\Requests\Admin\Subscription;
use Illuminate\Foundation\Http\FormRequest;
class UpdatePlanRequest extends FormRequest {
    public function authorize(): bool { return $this->user()?->role === 'super_admin'; }
    public function rules(): array {
        return [
            'code' => ['sometimes','string','max:50','unique:subscription_plans,code,'.$this->route('plan')],
            'name' => ['sometimes','string','max:100'],
            'description' => ['nullable','string','max:1000'],
            'billing_period' => ['sometimes','in:monthly,yearly'],
            'price_amount' => ['sometimes','numeric','min:0'],
            'currency' => ['sometimes','string','size:3'],
            'is_active' => ['sometimes','boolean'],
            'sort_order' => ['sometimes','integer','min:0'],
            'limits' => ['sometimes','array'],
            'limits.*.limit_key' => ['required_with:limits','string','max:80'],
            'limits.*.limit_value' => ['nullable','integer','min:0'],
        ];
    }
}
