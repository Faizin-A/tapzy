<?php

namespace App\Http\Requests\Merchant;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UpdateMerchantAccountRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['name', 'username', 'email'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }
        if (is_string($this->input('username'))) {
            $this->merge(['username' => strtolower($this->input('username'))]);
        }
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower($this->input('email'))]);
        }
    }

    public function authorize(): bool
    {
        return $this->user() instanceof User && $this->user()->role === 'merchant';
    }

    protected function passedValidation(): void
    {
        if ($this->filled('password') && ! Hash::check((string) $this->input('current_password'), (string) $this->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'Password lama tidak sesuai.']);
        }
    }

    public function rules(): array
    {
        $userId = (int) $this->user()->getKey();

        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'username' => ['sometimes', 'required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9][a-z0-9._-]*$/', Rule::unique('users', 'username')->ignore($userId)],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'current_password' => ['required_with:password', 'string'],
            'password' => ['sometimes', 'required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
            'password_confirmation' => ['required_with:password', 'string'],
            'role' => ['prohibited'],
            'store_id' => ['prohibited'],
            'is_primary' => ['prohibited'],
            'activation_status' => ['prohibited'],
            'activated_at' => ['prohibited'],
            'activation_expires_at' => ['prohibited'],
        ];
    }
}
