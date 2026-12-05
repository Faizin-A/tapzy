<?php

namespace App\Http\Requests\Merchant\Queue;

use Illuminate\Foundation\Http\FormRequest;

class UpdateQueueOrderPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'merchant';
    }

    public function rules(): array
    {
        return [
            'payment_status' => ['required', 'in:unpaid,paid'],
            'store_id' => ['prohibited'],
        ];
    }
}
