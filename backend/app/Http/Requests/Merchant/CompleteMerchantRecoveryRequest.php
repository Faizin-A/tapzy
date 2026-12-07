<?php

namespace App\Http\Requests\Merchant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class CompleteMerchantRecoveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => ['bail', 'required', 'string', 'size:64', 'alpha_num'],
            'password' => ['required', 'string', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
            'password_confirmation' => ['required_with:password', 'string'],
        ];
    }

    public function messages(): array
    {
        $message = 'Token recovery tidak valid atau sudah kedaluwarsa.';

        return [
            'token.required' => $message,
            'token.string' => $message,
            'token.size' => $message,
            'token.alpha_num' => $message,
        ];
    }
}
