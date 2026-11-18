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

        if (is_string($username)) {
            $this->merge(['username' => Str::lower(trim($username))]);
        }
        if (is_string($email)) {
            $this->merge(['email' => Str::lower(trim($email))]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'username' => ['required_without:email', 'string', 'max:50'],
            'email' => ['required_without:username', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }
}
