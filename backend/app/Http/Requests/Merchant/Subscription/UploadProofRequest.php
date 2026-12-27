<?php

namespace App\Http\Requests\Merchant\Subscription;

use Illuminate\Foundation\Http\FormRequest;

class UploadProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'merchant';
    }

    public function rules(): array
    {
        return [
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'proof.required' => 'Pilih file bukti pembayaran terlebih dahulu.',
            'proof.file' => 'File bukti pembayaran tidak valid.',
            'proof.uploaded' => 'Unggahan gagal. Pastikan ukuran file tidak melebihi 5 MB dan coba lagi.',
            'proof.mimes' => 'Bukti pembayaran harus berformat JPG, PNG, atau PDF.',
            'proof.max' => 'Ukuran bukti pembayaran maksimal 5 MB.',
        ];
    }
}
