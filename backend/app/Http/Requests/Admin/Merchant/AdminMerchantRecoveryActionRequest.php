<?php

namespace App\Http\Requests\Admin\Merchant;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class AdminMerchantRecoveryActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->role === 'super_admin'
            && $user->store_id === null
            && ! $user->trashed();
    }

    public function rules(): array
    {
        return [
            'delivery_method' => ['sometimes', 'string', 'in:manual,phone,whatsapp,other'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
