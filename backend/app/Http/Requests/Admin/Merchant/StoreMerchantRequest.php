<?php

namespace App\Http\Requests\Admin\Merchant;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMerchantRequest extends FormRequest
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
        return $this->user() instanceof User && $this->user()->role === 'super_admin';
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9][a-z0-9._-]*$/', Rule::unique('users', 'username')],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'store_id' => ['required', 'integer', Rule::exists('stores', 'id')->whereNull('deleted_at')],
            'is_primary' => ['sometimes', 'boolean'],
            'role' => ['prohibited'],
            'activation_status' => ['prohibited'],
            'activated_at' => ['prohibited'],
            'activation_expires_at' => ['prohibited'],
        ];
    }
}
