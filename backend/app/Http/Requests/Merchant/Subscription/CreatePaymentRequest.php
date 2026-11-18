<?php
namespace App\Http\Requests\Merchant\Subscription;
use Illuminate\Foundation\Http\FormRequest;
class CreatePaymentRequest extends FormRequest {
    public function authorize(): bool { return $this->user()?->role === 'merchant'; }
    public function rules(): array {
        return [
            'plan_id' => ['required','integer','exists:subscription_plans,id'],
            'billing_period' => ['required','in:monthly,yearly'],
            'idempotency_key' => ['required','string','max:120'],
        ];
    }
}
