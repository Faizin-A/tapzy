<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $username = $this->input('username');
        $email = $this->input('email');
        $storeCode = $this->input('store_code');

        if (is_string($username)) {
            $this->merge(['username' => Str::lower(trim($username))]);
        }
        if (is_string($email)) {
            $this->merge(['email' => Str::lower(trim($email))]);
        }
        if (is_string($storeCode)) {
            $this->merge(['store_code' => Str::upper(trim($storeCode))]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $emailRules = ['required_without:username'];
        if ($this->filled('store_code')) {
            $emailRules[] = 'prohibited';
        } else {
            $emailRules = [...$emailRules, 'string', 'email', 'max:255'];
        }

        return [
            'store_code' => ['nullable', 'string', 'max:20'],
            'username' => ['required_without:email', 'string', 'max:50'],
            'email' => $emailRules,
            'password' => ['required', 'string'],
        ];
    }
}
