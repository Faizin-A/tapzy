<?php

namespace App\Http\Requests\Merchant;

use Illuminate\Foundation\Http\FormRequest;

class ActivateMerchantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => strtolower(trim($this->input('username')))]);
        }

        if (is_string($this->input('activation_code'))) {
            $this->merge(['activation_code' => strtoupper(trim($this->input('activation_code')))]);
        }
    }

    public function rules(): array
    {
        return [
            'activation_code' => ['required', 'string', 'regex:/^[A-HJ-NP-Z2-9]{4}(?:-[A-HJ-NP-Z2-9]{4}){5}$/i'],
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'alpha_dash', 'not_in:admin'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'role' => ['prohibited'],
            'store_id' => ['prohibited'],
            'is_primary' => ['prohibited'],
            'activation_status' => ['prohibited'],
            'activated_at' => ['prohibited'],
            'activation_expires_at' => ['prohibited'],
            'store_name' => ['required', 'string', 'max:150'],
            'store_phone' => ['nullable', 'string', 'max:30'],
            'store_address' => ['nullable', 'string', 'max:1000'],
            'google_maps_url' => ['nullable', 'url', 'max:255'],
        ];
    }
}
