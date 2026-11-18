<?php

namespace App\Http\Requests\Admin\Merchant;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class ResetMerchantPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User && $this->user()->role === 'super_admin';
    }

    public function rules(): array
    {
        return ['password' => ['required', 'string', 'min:12', 'confirmed']];
    }
}
